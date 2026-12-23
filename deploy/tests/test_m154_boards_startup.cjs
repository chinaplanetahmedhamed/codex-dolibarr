// Initial load owns the first read. A restored page must resume polling.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ops = path.join(__dirname, '../../custom/chinaplanetoperations');
const src = fs.readFileSync(path.join(ops, 'js/boards.js'), 'utf8');
const start = src.indexOf('function setupBoardsLive(){');
const end = src.indexOf('\n}', start);
assert.ok(start >= 0 && end > start);
const handlers = {};
const node = {setAttribute(){}, append(){}, after(){}, addEventListener(){}};
const events = [];
const sync = {start(){events.push('start')}, stop(){events.push('stop')}, wake(){events.push('wake')}};
vm.runInNewContext(src.slice(start, end + 2) + '\nsetupBoardsLive();', {
    cfg:{}, el:()=>node, wsText:(_, en)=>en, readBoardsView(){}, dialog:node, cardDialog:node,
    document:{...node,querySelector:()=>node,getElementById:()=>node},
    window:{addEventListener:(event, fn)=>{handlers[event]=fn}},
    CPBoardsLive:{createSync:()=>sync}
});
handlers.pageshow({persisted:false});
assert.deepEqual(events, [], 'Duplicate request on initial navigation');
assert.match(src, /load\(\)\.then\(.*liveSync\.start\(\)/);
handlers.pagehide();
handlers.pageshow({persisted:true});
assert.deepEqual(events, ['stop','start','wake']);
const php = fs.readFileSync(path.join(ops, 'tasks/boards.php'), 'utf8');
const bootstrap = php.indexOf("require $_SERVER['DOCUMENT_ROOT']");
assert.ok(bootstrap > 0);
assert.match(php.slice(0,bootstrap), /\$_SERVER\['QUERY_STRING'\] \?\?= ''/);
console.log('PASS M154 initial read, restored page polling and bare URL bootstrap');
