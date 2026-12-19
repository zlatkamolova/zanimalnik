import { Controller } from '@hotwired/stimulus';

/* "Остават N знака" under a field with a maxlength (see the row macro in templates/_form.html.twig).
   Counts the way the browser's own maxlength does, so zero is exactly where typing stops.
   Without JavaScript the template shows the static limit. */
export default class extends Controller {
    static targets = ['output', 'progress'];

    connect() {
        this.input = this.element.querySelector('[maxlength]');
        if (!this.input) {
            return;
        }
        this.update = this.update.bind(this);
        this.input.addEventListener('input', this.update);
        this.progressTarget.max = this.input.maxLength;
        this.progressTarget.hidden = false;
        this.update();
    }

    disconnect() {
        this.input?.removeEventListener('input', this.update);
    }

    update() {
        const max = this.input.maxLength;
        const left = Math.max(0, max - this.input.value.length);
        this.progressTarget.value = max - left;
        const {empty, one, many} = this.outputTarget.dataset;
        this.outputTarget.textContent = left === 0 ? empty : (left === 1 ? one : many.replace('%left%', left));
        this.outputTarget.classList.toggle('is-low', left <= Math.max(5, Math.round(max / 10)));
    }
}
