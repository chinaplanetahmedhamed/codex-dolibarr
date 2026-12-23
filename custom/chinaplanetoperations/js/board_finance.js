/* Boards only prepares values. The native salary card owns review and recording. */
(() => {
    'use strict';
    function net(basic, bonus, deductions) {
        const values = [basic, bonus, deductions];
        if (values.some(v => !/^\d{1,14}(?:\.\d{1,2})?$/.test(v))) return null;
        const cents = values.map(v => {
            const [units, fraction = ''] = v.split('.');
            return BigInt(units) * 100n + BigInt(fraction.padEnd(2,'0'));
        });
        const sum = cents[0] + cents[1] - cents[2];
        if (sum <= 0n || sum >= 10000000000000000n) return null;
        return (sum / 100n).toString() + '.' + (sum % 100n).toString().padStart(2, '0');
    }
    if (typeof document === 'undefined') {
        module.exports = net;
        return;
    }
    const root = document.getElementById('cp-books');
    if (!root) return;
    const tr = (en, ar) => root.dir === 'rtl' ? ar : en;
    const payroll = root.querySelector('[data-payroll]');
    if (payroll) {
        const employee = payroll.elements.fk_user;
        const button = payroll.querySelector('button[type="submit"]');
        const fields = ['basic','bonus','deductions'].map(k => payroll.querySelector('[data-pay="'+k+'"]'));
        const label = payroll.elements.label.value;
        function recalc() {
            const pay = fields.map(el => el.value);
            const amount = net(...pay);
            payroll.elements.amount.value = amount || '';
            button.disabled = !amount || !employee.value || employee.selectedOptions[0].disabled;
            payroll.elements.label.value = label + ' (' + pay[0] + ' + ' + pay[1] + ' - ' + pay[2] + ')';
            fields[2].setCustomValidity(amount || !employee.value ? '' : tr('Check amounts. Net must be positive.','راجع المبالغ. يجب أن يكون الصافي موجبًا.'));
        }
        function select() {
            fields[0].value = employee.selectedOptions[0]?.dataset.base || '0.00';
            fields[1].value = fields[2].value = '0.00';
            recalc();
        }
        employee.addEventListener('change',select);
        fields.forEach(el => el.addEventListener('input',recalc));
        payroll.addEventListener('submit', e => {
            recalc();
            if (button.disabled || !payroll.reportValidity()) e.preventDefault();
        });
        select();
    }
    const filter = root.querySelector('[data-filter]');
    filter?.addEventListener('input', () => {
        const q = filter.value.trim().toLocaleLowerCase().replaceAll(',','');
        for (const row of root.querySelectorAll('tbody tr')) {
            row.hidden = !row.textContent.toLocaleLowerCase().replaceAll(',','').includes(q);
        }
    });
    root.querySelector('[data-print]')?.addEventListener('click', () => window.print());
})();
