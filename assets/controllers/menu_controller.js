import { Controller } from '@hotwired/stimulus';

// The journal's native disclosure still works with JavaScript disabled.
export default class extends Controller {
    connect() {
        this.dismiss = (event) => {
            if (!this.element.open) return;
            if (event.key === 'Escape') {
                this.element.open = false;
                this.element.querySelector('summary').focus();
            } else if (event.type !== 'keydown' && !this.element.contains(event.target)) {
                this.element.open = false;
            }
        };
        for (const event of ['click', 'focusin', 'keydown', 'turbo:before-cache']) {
            document.addEventListener(event, this.dismiss);
        }
    }

    disconnect() {
        for (const event of ['click', 'focusin', 'keydown', 'turbo:before-cache']) {
            document.removeEventListener(event, this.dismiss);
        }
    }
}
