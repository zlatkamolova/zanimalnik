import { Controller } from '@hotwired/stimulus';

// Match the chosen situation, then rotate through its alternatives without repeats.
export default class extends Controller {
    static targets = ['form', 'idea', 'pick', 'another', 'result', 'content'];

    connect() {
        this.formTarget.hidden = false;
        this.reset();
    }

    reset() {
        this.remaining = [];
        this.resultTarget.hidden = true;
        this.pickTarget.hidden = false;
        this.anotherTarget.hidden = true;
    }

    pick() {
        const { time, company, place } = Object.fromEntries(new FormData(this.formTarget));
        if (!this.remaining.length) {
            const keys = [`${time}.${company}.${place}`, `${time}.any.${place}`, `${time}.${company}.any`];
            this.remaining = this.ideaTargets.filter(idea => keys.includes(idea.dataset.key));
        }
        const options = this.remaining.filter(idea => idea !== this.last);
        const choice = options[Math.floor(Math.random() * options.length)];
        this.remaining = this.remaining.filter(idea => idea !== choice);
        this.last = choice;

        // Copy just the heading and text. The originals stay available in the reading list.
        const title = document.createElement('h2');
        title.textContent = choice.querySelector('h4').textContent;
        this.contentTarget.replaceChildren(title, choice.querySelector('p').cloneNode(true));
        this.pickTarget.hidden = true;
        this.anotherTarget.hidden = false;
        this.resultTarget.hidden = false;
        this.resultTarget.scrollIntoView({ block: 'nearest' });
    }
}
