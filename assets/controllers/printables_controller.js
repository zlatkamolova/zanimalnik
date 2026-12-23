import { Controller } from '@hotwired/stimulus';

// Without JS the thumbnails link directly to the large images and all PDFs still work.
export default class extends Controller {
    static targets = ['sheet', 'filters', 'count', 'dialog', 'name', 'image', 'full', 'download'];

    connect() {
        this.filtersTarget.hidden = false;
    }

    filter({ currentTarget }) {
        const path = currentTarget.dataset.path;
        for (const button of this.filtersTarget.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(button === currentTarget));
        }
        for (const sheet of this.sheetTargets) {
            sheet.hidden = path !== '' && sheet.dataset.path !== path;
        }
        this.countTarget.textContent = this.visible.length;
    }

    get visible() {
        return this.sheetTargets.filter(sheet => !sheet.hidden);
    }

    preview(event) {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !this.dialogTarget.showModal) return;
        event.preventDefault();
        this.show(event.currentTarget.closest('li'));
        this.dialogTarget.showModal();
    }

    show(sheet) {
        this.current = sheet;
        this.nameTarget.textContent = sheet.querySelector('h3').textContent;
        this.fullTarget.href = sheet.querySelector('.print-thumbnail').href;
        this.imageTarget.src = this.fullTarget.href;
        this.imageTarget.alt = this.nameTarget.textContent;
        this.downloadTarget.href = sheet.querySelector('[download]').href;
    }

    step(delta) {
        const pages = this.visible.filter(sheet => sheet.querySelector('.print-thumbnail'));
        this.show(pages[(pages.indexOf(this.current) + delta + pages.length) % pages.length]);
    }

    previous() { this.step(-1); }
    next() { this.step(1); }
    close() { this.dialogTarget.close(); }

    backdrop(event) {
        if (event.target === this.dialogTarget) this.close();
    }
}
