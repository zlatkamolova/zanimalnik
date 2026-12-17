import { Controller } from '@hotwired/stimulus';

// A what-if estimate, not billing data. Only the two rates are stored, per browser and model.
export default class extends Controller {
    static targets = ['price', 'estimate'];
    static values = { model: String, input: Number, output: Number, total: Number };

    connect() {
        this.key = 'zanimalnik.prices.' + this.modelValue;
        try {
            const saved = JSON.parse(localStorage.getItem(this.key));
            if (Array.isArray(saved)) this.priceTargets.forEach((field, i) => field.value = saved[i] ?? '');
        } catch { /* Private browsing can disable storage. */ }
        this.calculate();
    }

    calculate(event) {
        const fields = this.priceTargets;
        if (event) {
            try { localStorage.setItem(this.key, JSON.stringify(fields.map(field => field.value))); }
            catch { /* Still calculate in memory. */ }
        }
        const values = fields.map(field => field.value.trim().replace(',', '.'));
        if (values.some(value => value && !/^(?:\d+\.?\d*|\.\d+)$/.test(value))) {
            this.estimateTarget.textContent = 'Въведи положителна цена или 0.';
            return;
        }
        if (values.includes('')) {
            this.estimateTarget.textContent = '';
            return;
        }

        const [input, output] = values.map(Number);
        const unknown = Math.max(0, this.totalValue - this.inputValue - this.outputValue);
        const known = this.inputValue * input + this.outputValue * output;
        const usd = new Intl.NumberFormat('bg-BG', { style: 'currency', currency: 'USD', maximumFractionDigits: 6 });
        const estimate = rate => usd.format((known + unknown * rate) / 1e6);
        const min = estimate(Math.min(input, output));
        const max = estimate(Math.max(input, output));
        this.estimateTarget.textContent = min === max ? min : min + ' – ' + max;
    }
}
