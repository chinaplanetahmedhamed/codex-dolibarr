<?php
/** Private loopback-only synthetic HTTP acceptance. No real ERP configuration. */
$root = 'FIXTURE_ROOT';
$port = 18444;
$existing = @stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, .1);
if ($existing) { fclose($existing); throw new RuntimeException('Synthetic port is already occupied'); }
$process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root, $root.'/deploy/tests/fixtures/m144_router.php'], [['file','/dev/null','r'],['file','/dev/null','a'],['file','/dev/null','a']], $pipes, $root);
if (!is_resource($process)) throw new RuntimeException('Synthetic server unavailable');
function m144Require($condition) { if (!$condition) throw new RuntimeException('Synthetic HTTP acceptance failed'); }
function m144Get($query) {
    global $port;
    $context = stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>5]]);
    $body = file_get_contents('http://127.0.0.1:'.$port.'/custom/chinaplanetcustomercenter/balance.php?'.$query, false, $context);
    m144Require($body !== false && strpos(implode("\n",$http_response_header), 'X-M144-Fixture: synthetic-only') !== false);
    preg_match('~HTTP/\S+ (\d+)~', $http_response_header[0], $match);
    m144Require(strpos($body,'Fatal error') === false && strpos($body,'Warning:') === false);
    return [(int)$match[1],$body];
}
try {
    $started = false;
    for ($attempt=0; $attempt<40; $attempt++) {
        $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, .1);
        if ($socket) { fclose($socket); $started = true; break; }
        usleep(50000);
    }
    m144Require($started && proc_get_status($process)['running']);
    [$status,$body] = m144Get('projectid=10');
    m144Require($status === 200 && strpos($body,'DEMO-10') !== false && strpos($body,'100.00') !== false
        && strpos($body,'CNY') === false && strpos($body,'Published other-project cost') === false
        && strpos($body,'currency=USD') !== false && strpos($body,'projectid=10') !== false
        && strpos($body,'has not been published') !== false && strpos($body,'PRIVATE HIDDEN') === false);
    [$status,$body] = m144Get('projectid=14');
    m144Require($status === 200 && strpos($body,'No published balance') !== false && strpos($body,'0.00') === false && strpos($body,'CNY') === false);
    [$status,$body] = m144Get('');
    m144Require($status === 200 && strpos($body,'75.00') !== false && strpos($body,'Published other-project cost') !== false);
    foreach (['projectid=11','projectid=12','projectid=99','projectid=-1','projectid[]=10'] as $query) {
        [$status,$body] = m144Get($query);
        m144Require($status === 403 && strpos($body,'PRIVATE') === false && strpos($body,'Published project receipt') === false);
    }
    [$status,$body] = m144Get('projectid=10&published=1');
    m144Require($status === 200 && strpos($body,'400.00') !== false && strpos($body,'DEMO-10') !== false && strpos($body,'PRIVATE source') === false && strpos($body,'Published project receipt') === false);
    [$status,$body] = m144Get('empty=1');
    m144Require($status === 200 && strpos($body,'0.00') === false && strpos($body,'No published balance') !== false);
    echo "M144_HTTP_NATIVE_PASS 10\n";
} finally {
    proc_terminate($process);
    proc_close($process);
}
