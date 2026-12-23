/* Only the selected authorized movement goes onto the internal A4 copy. */
(() => {
    'use strict';
    const root = document.getElementById('cp-books') || document.getElementById('cpo-account');
    if (!root) return;
    const tr = (en, ar) => root.dir === 'rtl' ? ar : en;
    const clear = () => {
        document.body.classList.remove('mb-voucher-print');
        document.getElementById('mb-paper')?.remove();
    };
    window.addEventListener('afterprint', clear);
    root.addEventListener('click', e => {
        const btn = e.target.closest('[data-voucher]');
        if (!btn) return;
        clear();
        const doc = JSON.parse(btn.dataset.voucher);
        const sheet = document.createElement('article');
        sheet.id = 'mb-paper';
        sheet.dir = root.dir;
        function add(tag, value) {
            const node = document.createElement(tag);
            node.textContent = value;
            sheet.append(node);
        }
        add('h2', doc.company);
        add('p', doc.customer ? tr('Internal customer account copy','نسخة داخلية لحساب العميل') : tr('Internal treasury copy','نسخة داخلية للخزينة'));
        add('h1', doc.title);
        for (const [key, value] of [
            [tr('Date','التاريخ'),doc.day], [doc.customer ? tr('Customer','العميل') : tr('Account','الخزنة'),doc.account],
            [tr('Description','البيان'),doc.label],[tr('Amount','المبلغ'),doc.amount]
        ]) {
            add('small', key);
            add('bdi', value || '—');
        }
        add('footer', tr('Prepared by ____________________          Received by ____________________','توقيع المحاسب ____________________          توقيع المستلم ____________________'));
        document.body.append(sheet);
        document.body.classList.add('mb-voucher-print');
        window.print();
    });
})();
