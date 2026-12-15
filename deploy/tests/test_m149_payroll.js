'use strict';
const assert = require('node:assert/strict');
const net = require('../../custom/chinaplanetoperations/js/board_finance.js');
assert.equal(net('1000.50','210.40','5.12'),'1205.78');
assert.equal(net('1000.01','0','1000'),'0.01');
assert.equal(net('99000001000000.01','0.09','0.1'),'99000001000000.00');
for (const bad of ['', '12.999', '-1', '100e1', 'bad', '0.000']) {
    for (const pos of [0,1,2]) {
        const args=['1','2','0'];
        args[pos]=bad;
        assert.equal(net(...args),null);
    }
}
assert.equal(net('1','0','1'),null);
assert.equal(net('1','0','1.01'),null);
console.log('M149 payroll preview passed');

// Exercise print isolation without opening the OS print dialog.
const fs = require('node:fs');
const vm = require('node:vm');
const events = {};
const root = {dir:'rtl',addEventListener:(key,func)=>{events[key]=func;}};
const classes = new Set();
let paper,printed=0;
const document = {
    getElementById:id=>id==='cp-books'?root:paper,
    createElement:tag=>({tag,children:[],append(node){this.children.push(node);},remove(){paper=undefined;}}),
    body:{classList:{add:k=>classes.add(k),remove:k=>classes.delete(k)},append(node){paper=node;}}
};
const window = {
    addEventListener:(key,func)=>{events[key]=func;},
    print(){printed++;assert.ok(classes.has('mb-voucher-print'));}
};
vm.runInNewContext(fs.readFileSync(require.resolve('../../custom/chinaplanetoperations/js/board_voucher.js'),'utf8'),{document,window});
const doc={title:'Test receipt',day:'2026-12-15',amount:'1,000.00 USD',label:'<b>literal</b>',account:'Box 1'};
const click=()=>events.click({target:{closest:()=>({dataset:{voucher:JSON.stringify(doc)}})}});
for (const customer of [true,false]) {
    doc.customer=customer;
    click();
    const labels=paper.children.map(n=>n.textContent);
    assert.ok(labels.includes(customer?'العميل':'الخزنة'));
    assert.ok(labels.includes(doc.label) && labels.includes(doc.amount));
    assert.equal(paper.dir,'rtl');
    events.afterprint();
    assert.equal(classes.size,0);
    assert.equal(paper,undefined);
}
assert.equal(printed,2);
console.log('M149 A4 selection, text escaping and cleanup passed');
