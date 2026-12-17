import { Controller } from '@hotwired/stimulus';

// Closing the invitation switches back to an ordinary question without losing a draft.
export default class extends Controller {
    connect() {
        this.sync();
    }

    sync() {
        const input = this.element.querySelector('textarea');
        input.disabled = !this.element.open;
        input.required = this.element.open;
    }
}
