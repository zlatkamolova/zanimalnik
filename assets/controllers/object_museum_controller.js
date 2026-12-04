import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['editor', 'name', 'note', 'previewHeading', 'labelName', 'labelNote', 'printButton'];

    initialize() {
        this.exampleName = this.labelNameTarget.textContent;
        this.exampleNote = this.labelNoteTarget.textContent;
    }

    connect() {
        this.editorTarget.disabled = false;
        this.update();
    }

    update() {
        const name = this.nameTarget.value.trim();
        const note = this.noteTarget.value.replace(/\s+/g, ' ').trim();

        const isExample = !name && !note;

        this.previewHeadingTarget.textContent = isExample ? 'Примерна табелка' : 'Преглед на табелката';
        this.labelNameTarget.textContent = isExample ? this.exampleName : name;
        this.labelNoteTarget.textContent = isExample ? this.exampleNote : note;
        this.printButtonTarget.disabled = !name || !note;
    }

    print() {
        this.update();
        if (!this.printButtonTarget.disabled) {
            window.print();
        }
    }
}
