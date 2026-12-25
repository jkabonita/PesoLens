(() => {
    'use strict';
    const data = JSON.parse(document.getElementById('money-data')?.textContent || '{"fx":[]}');
    const rates = Object.fromEntries(data.fx.map(row => [row.key, Number(row.value)]));
    rates.PHP = 1;
    const amount = document.getElementById('fx-amount'), from = document.getElementById('fx-from'), to = document.getElementById('fx-to');
    const money = value => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 2 }).format(value);
    function convert() {
        if (!amount || !from || !to) return;
        const output = document.getElementById('fx-output'), unit = document.getElementById('fx-unit');
        const value = Number(amount.value), ratio = rates[from.value] / rates[to.value];
        if (!amount.value || !Number.isFinite(value) || value < 0 || value > 1e9 || !Number.isFinite(ratio)) {
            output.textContent = 'Enter an amount from 0 to 1 billion'; unit.textContent = ''; return;
        }
        output.textContent = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 }).format(value * ratio) + ' ' + to.value;
        unit.textContent = '1 ' + from.value + ' = ' + new Intl.NumberFormat('en-PH', { maximumFractionDigits: 6 }).format(ratio) + ' ' + to.value;
    }
    [amount, from, to].forEach(control => control?.addEventListener('input', convert));
    document.getElementById('fx-swap')?.addEventListener('click', () => { [from.value, to.value] = [to.value, from.value]; convert(); });
    convert();
    const count = document.getElementById('transfer-count');
    function transferEstimate() {
        if (!count) return;
        const value = Number(count.value);
        document.querySelectorAll('[data-bank-card]').forEach(card => {
            const fee = card.dataset.unlimited === 'true' ? 0 : Math.max(0, value - Number(card.dataset.allowance)) * Number(card.dataset.fee);
            card.querySelector('[data-transfer-estimate]').textContent = !count.value || !Number.isInteger(value) || value < 0 || value > 1000 ? 'Check input' : money(fee);
        });
    }
    count?.addEventListener('input', transferEstimate); transferEstimate();
    document.querySelectorAll('[data-bank-filter]').forEach(button => button.addEventListener('click', () => {
        document.querySelectorAll('[data-bank-filter]').forEach(item => { item.classList.toggle('active', item === button); item.setAttribute('aria-pressed', String(item === button)); });
        let shown = 0;
        document.querySelectorAll('[data-bank-card]').forEach(card => { card.hidden = button.dataset.bankFilter === 'free' && card.dataset.unlimited !== 'true'; if (!card.hidden) shown++; });
        document.getElementById('bank-empty').hidden = shown > 0;
    }));
})();
