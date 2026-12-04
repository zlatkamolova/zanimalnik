import { Controller } from '@hotwired/stimulus';

/* "Остават N знака" under a field with a maxlength (see the row macro in templates/_form.html.twig).
   Counts the way the browser's own maxlength does, so zero is exactly where typing stops.
   The line starts hidden, so nothing dead is shown without JavaScript. */
export default class extends Controller {
    static targets = ['output'];

    connect() {
        this.input = this.element.querySelector('[maxlength]');
        if (!this.input) {
            return;
        }
        this.update = this.update.bind(this);
        this.input.addEventListener('input', this.update);
        this.outputTarget.hidden = false;
        this.update();
    }

    disconnect() {
        this.input?.removeEventListener('input', this.update);
    }

    update() {
        const max = this.input.maxLength;
        const left = Math.max(0, max - this.input.value.length);
        this.outputTarget.textContent = 0 === left ? 'Няма повече място.' : (1 === left ? 'Остава 1 знак.' : `Остават ${left} знака.`);
        this.outputTarget.classList.toggle('is-low', left <= Math.max(5, Math.round(max / 10)));
    }
}
