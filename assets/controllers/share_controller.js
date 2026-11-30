import { Controller } from '@hotwired/stimulus';

/* "Share this quest": the device's own share sheet where there is one, otherwise the link is copied.
   The element starts hidden, so nothing dead is shown without JavaScript. */
export default class extends Controller {
    static targets = ['status'];
    static values = { title: String, text: String, url: String };

    connect() {
        this.canShare = typeof navigator.share === 'function';
        this.canCopy = Boolean(navigator.clipboard?.writeText);
        this.element.hidden = !(this.canShare || this.canCopy);
    }

    async share() {
        if (this.canShare) {
            try {
                await navigator.share({ title: this.titleValue, text: this.textValue, url: this.urlValue });
                return;
            } catch (error) {
                if (error.name === 'AbortError') {
                    return; // the visitor closed the sheet
                }
            }
        }
        try {
            await navigator.clipboard.writeText(this.urlValue);
            this.say('Връзката е копирана.');
        } catch {
            this.say('Не успях да копирам връзката. Вземи я от адресната лента.');
        }
    }

    say(message) {
        this.statusTarget.textContent = message;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.statusTarget.textContent = ''; }, 4000);
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
