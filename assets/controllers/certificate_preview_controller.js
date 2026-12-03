import { Controller } from '@hotwired/stimulus';

/* The form of the Bureau: shows the certificate as it will look while the visitor types and chooses.
   Only a picture of what the server will make: the texts are tidied the same way (trimmed; the action keeps its line breaks) and
   fitted into the same boxes on the same sheet (the rules come from App\Certificate\CertificateLayout),
   and the number is not known until the certificate is issued. */
export default class extends Controller {
    static targets = ['preview', 'sheet', 'ornament', 'name', 'action', 'legal'];
    static values = { name: String, action: String, rules: Object };

    connect() {
        // without scripts there is nothing to keep it true, so it is shown only from here
        this.previewTarget.hidden = false;
        this.update();
        // the type sizes depend on the fonts of the site: fit again once they are in
        document.fonts?.ready.then(() => this.update());
    }

    update() {
        const rules = this.rulesValue;
        const legal = this.chosen('certificate[legal]');
        const design = this.chosen('certificate[design]');
        const orientation = this.chosen('certificate[orientation]');
        const sheet = rules.sheets[orientation];

        // the sheet: turned the chosen way, in the colours and with the ornaments of the chosen design
        this.swap('cert-design-', design);
        this.swap('cert-sheet-', orientation);
        const places = {
            w: sheet.width, h: sheet.height, heading: sheet.heading, text: sheet.text, fields: sheet.fields, legal: sheet.legal.bottom,
            date: sheet.date, 'seal-x': sheet.seal.x, 'seal-y': sheet.seal.y, 'qr-x': sheet.qr.x, 'qr-y': sheet.qr.y, qr: sheet.qr.size,
        };
        Object.entries(places).forEach(([name, value]) => this.sheetTarget.style.setProperty(`--sheet-${name}`, value));
        const ornament = this.ornamentTarget.dataset.url.replace('-design-', design).replace('-orientation-', orientation);
        if (this.ornamentTarget.getAttribute('src') !== ornament) {
            this.ornamentTarget.setAttribute('src', ornament);
        }

        // without the solemn text the name and the action get its room
        const shown = this.legalTargets.filter((text) => {
            text.hidden = text.dataset.value !== legal;

            return !text.hidden;
        });
        const boxes = shown.length ? sheet.with : sheet.without;

        this.fill(this.nameTarget, 'certificate[name]', this.nameValue);
        this.fit(this.nameTarget, rules.name, boxes.name);
        this.fill(this.actionTarget, 'certificate[action]', this.actionValue);
        this.fit(this.actionTarget, rules.action, boxes.action);
        shown.forEach((text) => this.fit(text, rules.legal, sheet.legal.height));
    }

    /* One class of a kind on the sheet: "cert-design-…", "cert-sheet-…". */
    swap(prefix, value) {
        [...this.sheetTarget.classList]
            .filter((name) => name.startsWith(prefix))
            .forEach((name) => this.sheetTarget.classList.remove(name));
        this.sheetTarget.classList.add(prefix + value);
    }

    /* An empty field shows an example, set apart as one. */
    fill(target, field, example) {
        const lines = (this.element.querySelector(`[name="${field}"]`)?.value ?? '').split(/\r\n|[\n\r]/)
            .map((line) => line.replace(/\s+/g, ' ').trim()).filter((line) => line !== '');
        // only the action keeps its lines (the sheet shows them with "white-space: pre-line")
        const text = lines.join(target === this.actionTarget ? '\n' : ' ');
        target.textContent = text || example;
        target.classList.toggle('cert-example', text === '');
    }

    /* Makes the type smaller, half a point at a time, until the text fits a box that many millimetres tall. */
    fit(target, rule, height) {
        const limit = height * this.sheetTarget.clientWidth / this.sheetTarget.style.getPropertyValue('--sheet-w') + 1;
        target.style.lineHeight = rule.leading;
        target.style.maxHeight = `calc(${height} * var(--mm))`;
        for (let size = rule.max; size >= rule.min; size -= 0.5) {
            target.style.fontSize = `calc(${size} * var(--pt))`;
            if (target.scrollHeight <= limit) {
                break;
            }
        }
    }

    chosen(field) {
        return this.element.querySelector(`input[name="${field}"]:checked`)?.value ?? null;
    }
}
