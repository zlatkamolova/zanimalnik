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

    show(sheet, page = 0) {
        this.current = sheet;
        const thumbnail = sheet.querySelector('.print-thumbnail');
        this.pages = thumbnail.dataset.pages ? JSON.parse(thumbnail.dataset.pages) : [thumbnail.href];
        this.page = page < 0 ? this.pages.length - 1 : page;
        const suffix = this.pages.length > 1 ? ' · ' + (this.page + 1) + '/' + this.pages.length : '';
        this.nameTarget.textContent = sheet.querySelector('h3').textContent + suffix;
        this.fullTarget.href = this.pages[this.page];
        this.imageTarget.src = this.fullTarget.href;
        this.imageTarget.alt = this.nameTarget.textContent;
        this.downloadTarget.href = sheet.querySelector('[download]').href;
    }

    step(delta) {
        const next = this.page + delta;
        if (next >= 0 && next < this.pages.length) {
            this.show(this.current, next);
            return;
        }
        const sheets = this.visible.filter(sheet => sheet.querySelector('.print-thumbnail'));
        this.show(sheets[(sheets.indexOf(this.current) + delta + sheets.length) % sheets.length], delta < 0 ? -1 : 0);
    }

    previous() { this.step(-1); }
    next() { this.step(1); }
    close() { this.dialogTarget.close(); }

    backdrop(event) {
        if (event.target === this.dialogTarget) this.close();
    }
}
