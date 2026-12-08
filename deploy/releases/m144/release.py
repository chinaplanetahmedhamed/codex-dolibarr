#!/usr/bin/env python3
"""M144 seven-file, source-only release. Root, fixed verified targets, no DB writes."""
import datetime
import fcntl
import hashlib
import io
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import sys
import tarfile
import tempfile
import urllib.request

ROOT = Path('/root/m144-release-20261208-r5')
INBOX = Path('/home/codex-deploy/staging-inbox/m144-release-20261208')
PUBLIC = Path('/var/lib/codex-m144-release')
SOURCE = '5646d90a47f97794ad13cdba409025f132ef2eab'
APP = {
    'chinaplanetcustomercenter/balance.php',
    'chinaplanetcustomercenter/board.php',
    'chinaplanetcustomercenter/css/customer_home.css',
    'chinaplanetcustomercenter/langs/ar_SA/chinaplanetcustomercenter.lang',
    'chinaplanetcustomercenter/langs/en_US/chinaplanetcustomercenter.lang',
    'chinaplanetcustomercenter/lib/customer_home.lib.php',
    'chinaplanetcustomercenter/lib/financial.lib.php',
}
ORDER = [
    'chinaplanetcustomercenter/lib/financial.lib.php',
    'chinaplanetcustomercenter/css/customer_home.css',
    'chinaplanetcustomercenter/langs/ar_SA/chinaplanetcustomercenter.lang',
    'chinaplanetcustomercenter/langs/en_US/chinaplanetcustomercenter.lang',
    'chinaplanetcustomercenter/lib/customer_home.lib.php',
    'chinaplanetcustomercenter/balance.php',
    'chinaplanetcustomercenter/board.php',
]
TESTS = {
    'deploy/tests/test_m144_customer_home.php',
    'deploy/tests/fixtures/m144_portal.php',
    'deploy/tests/fixtures/m144_router.php',
    'deploy/tests/fixtures/m144/main.inc.php',
}

def need(ok, message):
    if not ok:
        raise RuntimeError(message)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def call(args, data=None, timeout=60):
    result = subprocess.run(args, input=data, capture_output=True, timeout=timeout)
    need(result.returncode == 0, 'Command failed: '+args[0]+' '+args[1]+' (details withheld)')
    return result.stdout

def save(path, value, public=False):
    data = (json.dumps(value, indent=2, sort_keys=True)+'\n').encode()
    temp = path.with_suffix('.writing')
    need(not temp.exists() and not temp.is_symlink(), 'Unexpected receipt temporary file')
    with temp.open('xb') as output:
        output.write(data)
        output.flush()
        os.fsync(output.fileno())
    temp.chmod(0o644 if public else 0o600)
    os.replace(temp, path)
    directory = os.open(path.parent, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(directory)
    finally:
        os.close(directory)

def safe(root, relative):
    path = root/relative
    need(str(path).startswith(str(root)+'/') and '..' not in Path(relative).parts, 'Unsafe relative path')
    for part in [path]+list(path.parents):
        if part == root.parent:
            break
        need(not part.is_symlink(), 'Symlink in release path')
    need(path.parent.is_dir(), 'Required module directory missing')
    return path

def current(path):
    need(not path.is_symlink(), 'Unexpected code symlink')
    if not path.exists():
        return None
    need(path.is_file() and path.stat().st_size < 500000, 'Unexpected source file')
    return digest(path.read_bytes())

def inventory(name):
    fmt = '{"id":{{json .Id}},"image":{{json .Image}},"running":{{json .State.Running}},"project":{{json (index .Config.Labels "com.docker.compose.project")}},"mounts":{{json .Mounts}},"ports":{{json .NetworkSettings.Ports}}}'
    obj = json.loads(call(['docker','inspect','-f',fmt,name]))
    mounts = [m for m in obj.pop('mounts') if m['Destination'] == '/var/www/html/custom']
    need(len(mounts) == 1, 'Custom mount mismatch')
    obj['custom_mount'] = {key:mounts[0][key] for key in ['Type','Name','Source','Destination','RW']}
    return obj

def guard_target(env, manifest):
    name = 'erp-staging-dolibarr-1' if env == 'backup' else 'vision_erp'
    observed = inventory(name)
    expected = manifest['targets'][env]
    for key in ['id','image','running','project','custom_mount','ports']:
        need(observed[key] == expected[key], 'Target changed: '+env+'/'+key)
    need(observed['running'] and observed['custom_mount']['RW'], 'Target is not running/writable')
    volume = 'erp-staging_erp-staging_custom' if env == 'backup' else 'vision-os_dolibarr_custom'
    need(observed['custom_mount']['Name'] == volume, 'Wrong volume')
    need(observed['custom_mount']['Source'] == '/var/lib/docker/volumes/'+volume+'/_data', 'Wrong root')
    if env == 'backup':
        need(observed['project'] == 'erp-staging' and observed['ports']['80/tcp'] == [{'HostIp':'127.0.0.1','HostPort':'18088'}], 'Backup isolation failed')
    return observed['id'], Path(observed['custom_mount']['Source'])

def flag_snapshot(container):
    # Read only three named settings; never output credentials or real financial rows.
    php = b'''<?php
    try {
      require '/var/www/html/conf/conf.php';
      $p=$dolibarr_main_db_prefix;if(!preg_match('/^[A-Za-z0-9_]+$/D',$p))throw new Exception();
      $db=new PDO('mysql:host='.$dolibarr_main_db_host.';port='.($dolibarr_main_db_port?:3306).';dbname='.$dolibarr_main_db_name.';charset=utf8mb4',$dolibarr_main_db_user,$dolibarr_main_db_pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
      $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
      $rows=$db->query("SELECT entity,name,value FROM ".$p."const WHERE entity IN(0,1) AND name IN('CPO_ACCOUNT_STATEMENTS_ENABLED','CPO_ACCOUNT_FINANCE_LINK_ENABLED','CPCC_BOARD_CASH_CUSTOMER_ENABLED') ORDER BY entity,name")->fetchAll(PDO::FETCH_ASSOC);
      foreach($rows as &$r)$r['value']=(int)$r['value'];unset($r);$db->rollBack();echo json_encode($rows);
    }catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();fwrite(STDERR,'M144 settings read failed');exit(1);}
    '''
    return json.loads(call(['docker','exec','-i',container,'php','-d','display_errors=0'], php))

def payload(manifest):
    path = ROOT/'code.tar.gz'
    need(digest(path.read_bytes()) == manifest['artifact_sha256'], 'Artifact checksum failed')
    files = {}
    with tarfile.open(path, 'r:gz') as archive:
        need({m.name for m in archive.getmembers()} == APP and len(archive.getmembers()) == len(APP), 'Artifact allowlist failed')
        for member in archive.getmembers():
            need(member.isfile() and member.size < 500000, 'Unsafe archive member')
            content = archive.extractfile(member).read()
            need(digest(content) == manifest['files'][member.name]['sha256'], 'Source hash failed')
            files[member.name] = content
    return files

def atomic(path, content, uid, gid, mode):
    need(not path.is_symlink(), 'Source changed to symlink')
    fd, temporary = tempfile.mkstemp(prefix='.m144-', dir=path.parent)
    try:
        with os.fdopen(fd, 'wb') as output:
            output.write(content)
            output.flush()
            os.fsync(output.fileno())
        os.chown(temporary, uid, gid)
        os.chmod(temporary, mode)
        os.replace(temporary, path)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)

def native_tests(container):
    bundle = ROOT/'tests.tar.gz'
    manifest = json.loads((ROOT/'manifest.json').read_text())
    need(digest(bundle.read_bytes()) == manifest['tests_sha256'], 'Test bundle checksum failed')
    with tarfile.open(bundle, 'r:gz') as archive:
        members = archive.getmembers()
        need(len(members) == len(TESTS) and {m.name for m in members} == TESTS, 'Test bundle allowlist failed')
        need(all(m.isfile() and m.size < 500000 for m in members), 'Unsafe test bundle member')
    tmp = '/tmp/m144-20261208-r5-'+container[:12]
    # Unique, root-private fixture workspace; custom/ points only at this target's deployed code.
    call(['docker','exec',container,'mkdir','-m','700',tmp])
    call(['docker','exec','-i',container,'tar','-xz','-C',tmp], bundle.read_bytes())
    call(['docker','exec',container,'ln','-s','/var/www/html/custom',tmp+'/custom'])
    call(['docker','exec',container,'ln','-s','/var/www/html',tmp+'/htdocs'])
    output = call(['docker','exec','-w',tmp,container,'php','deploy/tests/test_m144_customer_home.php'])
    need(b'M144 PASS 37 checks' in output, 'Native unit test failed')
    http = (ROOT/'http-check.php').read_bytes()
    need(digest(http) == manifest['http_check_sha256'], 'HTTP test checksum failed')
    http = http.replace(b'FIXTURE_ROOT', tmp.encode())
    # PHP process spawning is disabled in native images. Keep those protections intact.
    probe = b"<?php $s=@stream_socket_client('tcp://127.0.0.1:18444',$e,$m,.1);if($s){fclose($s);exit(1);}"
    call(['docker','exec','-i',container,'php'], probe)
    server = subprocess.Popen(['docker','exec','-w',tmp,container,'timeout','20s','php','-S','127.0.0.1:18444','-t',tmp,tmp+'/deploy/tests/fixtures/m144_router.php'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        output = call(['docker','exec','-i',container,'php'], http)
        need(b'M144_HTTP_NATIVE_PASS 10' in output, 'Native fixture HTTP test failed')
    finally:
        # The private server has an intrinsic 20-second lifetime; no unknown PID is killed.
        server.wait(timeout=25)
    return {'unit_checks':37,'http_scenarios':10,'storage':'in-memory SQLite; no native DB fixture writes','workspace':tmp}

def web_check(env, content):
    host = 'backup-erp.visiontrading.biz' if env == 'backup' else 'erp.visiontrading.biz'
    # Cloudflare rejects Python's public client with1010, including unchanged assets.
    # Check the canonical origin internally; public TLS acceptance uses the normal browser.
    base = 'http://127.0.0.1:8080' if env == 'live' else 'https://'+host
    headers = {'Host':host,'X-Forwarded-Proto':'https'} if env == 'live' else {}
    url = base+'/custom/chinaplanetcustomercenter/css/customer_home.css?v='+hashlib.sha1(content).hexdigest()
    with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=25) as response:
        observed = response.read()
        need(response.status == 200 and digest(observed) == digest(content), 'Served CSS hash mismatch')
    with urllib.request.urlopen(urllib.request.Request(base+'/custom/chinaplanetcustomercenter/board.php', headers=headers), timeout=25) as response:
        page = response.read()
        need(response.status == 200 and b'type="password"' in page and b'Fatal error' not in page, 'Anonymous route did not require login')
    return {'served_css_sha256':digest(observed),'anonymous_login_required':True,'transport':'canonical origin loopback; public TLS browser acceptance separate' if env == 'live' else 'public TLS'}

def source_verify(env, manifest, root):
    hashes = {path:current(safe(root, path)) for path in APP}
    need(all(hashes[path] == manifest['files'][path]['sha256'] for path in APP), 'Deployed source mismatch')
    return hashes

def rollback(env, manifest, state, root):
    # Refuse drift before touching any file. Never restore a database or settings.
    changed = state['changed']
    restore = []
    originals = {}
    for relative, original in state['original'].items():
        if original:
            data = (ROOT/env/'before'/relative).read_bytes()
            need(digest(data) == original['sha256'], 'Recovery backup mismatch')
            originals[relative] = data
    for relative in changed:
        observed = current(safe(root, relative))
        original = state['original'][relative]
        before = original['sha256'] if original else None
        need(observed in [before, manifest['files'][relative]['sha256']], 'Rollback refused later source changes')
        if observed == manifest['files'][relative]['sha256']:
            restore.append(relative)
    for relative in reversed(restore):
        path = safe(root, relative)
        original = state['original'][relative]
        if original is None:
            path.unlink()
        else:
            atomic(path, originals[relative], original['uid'], original['gid'], original['mode'])
    for relative, original in state['original'].items():
        need(current(safe(root, relative)) == (original['sha256'] if original else None), 'Rollback verification failed')
    state['status'] = 'ROLLED_BACK'
    save(ROOT/env/'state.json', state)

def main():
    need(os.geteuid() == 0 and len(sys.argv) == 4, 'Usage: root release.py <apply|verify|rollback> <backup|live> <manifest-sha256>')
    action, env, pin = sys.argv[1:]
    need(action in ['apply','verify','rollback'] and env in ['backup','live'], 'Unknown operation')
    os.umask(0o077)
    need(ROOT.is_dir() and not ROOT.is_symlink(), 'Root release directory missing')
    lock = (ROOT/'release.lock').open('a')
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    raw = (ROOT/'manifest.json').read_bytes()
    need(digest(raw) == pin, 'Manifest checksum failed')
    manifest = json.loads(raw)
    need(manifest['source_commit'] == SOURCE and set(manifest['files']) == APP, 'Wrong source or file allowlist')
    container, root = guard_target(env, manifest)
    files = payload(manifest)
    folder = ROOT/env
    if action == 'rollback':
        state = json.loads((folder/'state.json').read_text())
        rollback(env, manifest, state, root)
        print('M144_ROLLBACK_VERIFIED', env)
        return
    if action == 'verify':
        state = json.loads((folder/'state.json').read_text())
        need(state['status'] in ['SOURCE_VERIFIED','BROWSER_ACCEPTED'], 'Release not applied')
        hashes = source_verify(env, manifest, root)
        need(flag_snapshot(container) == state['settings_before'], 'Publication flags changed')
        web = web_check(env, files['chinaplanetcustomercenter/css/customer_home.css'])
        print('M144_INDEPENDENT_VERIFY', env, json.dumps(web))
        return
    need(not folder.exists(), 'Existing release state; inspect or use explicit verify/rollback')
    for relative, target in manifest['files'].items():
        need(current(safe(root, relative)) == manifest['targets'][env]['files'][relative], 'Baseline drift: '+relative)
    need(current(safe(root, 'chinaplanetcustomercenter/lib/board_cash_statement.lib.php')) == manifest['targets'][env]['files']['chinaplanetcustomercenter/lib/board_cash_statement.lib.php'], 'Cash projection dependency changed')
    folder.mkdir(mode=0o700)
    state = {'status':'PREPARED','changed':[],'original':{},'settings_before':flag_snapshot(container),'source_commit':SOURCE,'artifact_sha256':manifest['artifact_sha256'],'at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat()}
    for relative in APP:
        path = safe(root, relative)
        if path.exists():
            st = path.stat()
            data = path.read_bytes()
            target = folder/'before'/relative
            target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
            target.write_bytes(data)
            need(digest(target.read_bytes()) == manifest['targets'][env]['files'][relative], 'Backup readback failed')
            state['original'][relative] = {'sha256':digest(data),'uid':st.st_uid,'gid':st.st_gid,'mode':stat.S_IMODE(st.st_mode)}
        else:
            state['original'][relative] = None
    save(folder/'state.json', state)
    try:
        for relative in ORDER:
            path = safe(root, relative)
            need(current(path) == manifest['targets'][env]['files'][relative], 'Concurrent source change')
            original = state['original'][relative]
            parent = path.parent.stat()
            # Durable intent precedes replacement: recovery accepts before/after bytes.
            state['changed'].append(relative)
            save(folder/'state.json', state)
            atomic(path, files[relative], original['uid'] if original else parent.st_uid, original['gid'] if original else parent.st_gid, original['mode'] if original else 0o644)
        for relative in APP:
            if relative.endswith('.php'):
                call(['docker','exec',container,'php','-l','/var/www/html/custom/'+relative])
        synthetic = native_tests(container)
        hashes = source_verify(env, manifest, root)
        need(flag_snapshot(container) == state['settings_before'], 'Publication flags changed')
        web = web_check(env, files['chinaplanetcustomercenter/css/customer_home.css'])
        state['status'] = 'SOURCE_VERIFIED'
        state['files'] = hashes
        state['tests'] = synthetic
        state['web'] = web
        save(folder/'state.json', state)
        PUBLIC.mkdir(mode=0o755, exist_ok=True)
        PUBLIC.chmod(0o755)
        receipt = {k:state[k] for k in ['status','source_commit','artifact_sha256','at_utc','files','tests','web']}
        receipt.update({'target':env,'container':container,'recovery':str(folder),'database_mutations':False,'settings_mutations':False,'restart':False,'browser_acceptance':'pending'})
        save(PUBLIC/(env+'.json'), receipt, public=True)
        print('M144_SOURCE_VERIFIED', env, json.dumps(receipt, sort_keys=True))
    except Exception:
        rollback(env, manifest, state, root)
        print('M144_AUTOMATIC_ROLLBACK_VERIFIED', env)
        raise

if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print('M144_STOPPED', type(error).__name__, str(error), file=sys.stderr)
        sys.exit(1)
