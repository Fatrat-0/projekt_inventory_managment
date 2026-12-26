export function generateTemporaryPassword() {
    if (!globalThis.crypto?.getRandomValues) throw new Error('A biztonságos generálás ebben a böngészőben nem érhető el.');
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    const cutoff = Math.floor(256 / alphabet.length) * alphabet.length;
    let value = '';
    while (value.length < 24) {
        for (const byte of globalThis.crypto.getRandomValues(new Uint8Array(64))) {
            if (byte < cutoff) value += alphabet[byte % alphabet.length];
            if (value.length === 24) break;
        }
    }
    return value;
}
export async function copyPassword(input, isCurrent = () => true) {
    if (!isCurrent()) return null;
    if (!input?.value) return 'Előbb adj meg vagy generálj ideiglenes jelszót.';
    try {
        if (globalThis.isSecureContext && navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(input.value);
            return isCurrent() ? 'A jelszót a vágólapra másoltuk.' : null;
        }
    } catch { /* Continue with the user-initiated local fallback. */ }
    if (!isCurrent()) return null;
    const temporary = document.createElement('textarea');
    temporary.value = input.value;
    temporary.setAttribute('readonly', '');
    temporary.style.cssText = 'position:fixed;left:-10000px;top:0;';
    document.body.append(temporary);
    let copied = false;
    try { temporary.select(); copied = Boolean(document.execCommand?.('copy')); }
    catch { /* A manual alternative remains available. */ }
    finally { temporary.value = ''; temporary.remove(); input.focus(); }
    return copied ? 'A jelszót a vágólapra másoltuk.' : 'A másolást a böngésző nem engedte. Jelenítsd meg a jelszót, majd jelöld ki és másold kézzel (Ctrl+C).';
}

export default (config) => ({
    visible: false, length: 0, firstEntered: false, confirmationEntered: false, matches: false,
    score: null, partial: false, policyError: '', sequence: 0, strengthUnavailable: false, pending: false, requiredError: false,
    get strengthLevel() { return this.score === null ? 0 : Math.max(1, this.score); },
    get strengthLabel() { return ['Nagyon gyenge', 'Gyenge', 'Közepes', 'Erős'][this.strengthLevel - 1] ?? ''; },
    get strengthText() {
        return !this.length ? 'Még nincs jelszó' : this.length > this.config.max ? 'Nem értékelhető' : this.strengthUnavailable ? 'Nem érhető el' : this.pending ? 'Számítás folyamatban…' : this.strengthLabel || 'Számítás folyamatban…';
    },
    init() {
        const input = this.$el.querySelector('input');
        const form = input.form;
        let policy, alive = true, observedValue = '';
        let serverInvalid = input.getAttribute('aria-invalid') === 'true';
        this.input = input;
        this.form = form;
        this.stopStrength = () => {
            clearTimeout(this.strengthTimer);
            this.sequence++;
            this.worker?.terminate();
            this.worker = null;
            this.score = null;
            this.pending = false;
            this.partial = false;
        };
        this.refresh = event => {
            const first = form?.elements.namedItem('password');
            const confirmation = form?.elements.namedItem('password_confirmation');
            const changed = (config.newPassword || config.confirmation) && observedValue !== input.value;
            if (changed) { observedValue = input.value; serverInvalid = false; this.requiredError = false; }
            this.length = Array.from(input.value).length;
            this.firstEntered = Boolean(first?.value);
            this.confirmationEntered = Boolean(confirmation?.value);
            this.matches = Boolean(first?.value && confirmation?.value && first.value === confirmation.value);
            if (config.confirmation) {
                const error = !input.disabled && this.requiredError && !this.confirmationEntered ? 'Erősítsd meg az új jelszót.' : '';
                input.setCustomValidity(error);
                input.setAttribute('aria-invalid', String(Boolean(error || (this.firstEntered && this.confirmationEntered && !this.matches) || serverInvalid)));
            }
            if (!config.newPassword) return;
            const length = this.length;
            this.policyError = !input.disabled && length ? (length < config.min ? 'A jelszó legalább ' + config.min + ' karakterből álljon.'
                : length > config.max ? 'A jelszó legfeljebb ' + config.max + ' karakterből állhat.'
                : policy?.rejectsPassword(input.value) ? 'Ez a jelszó túl gyakori vagy ismerten gyenge. Válassz másik, egyedi jelszót vagy hosszú jelmondatot.' : '') : '';
            input.setCustomValidity(this.policyError || (this.requiredError && !length ? 'Add meg az új jelszót.' : ''));
            input.setAttribute('aria-invalid', String(Boolean(this.policyError || (this.requiredError && !length) || serverInvalid)));
            if (input.disabled || !length || length > config.max) { this.stopStrength(); return; }
            if (!changed) return;
            clearTimeout(this.strengthTimer);
            const id = ++this.sequence;
            this.score = null;
            this.pending = true;
            this.strengthUnavailable = false;
            this.strengthTimer = setTimeout(() => {
                if (!alive || id !== this.sequence || input.disabled) return;
                if (input.value !== observedValue) { this.refresh(); return; }
                try {
                    if (!this.worker) {
                        this.worker = new Worker(new URL('./password-strength.worker.js', import.meta.url), { type: 'module' });
                        const worker = this.worker;
                        worker.onmessage = ({ data }) => {
                            if (!alive || this.worker !== worker || data.id !== this.sequence) return;
                            if (input.value !== observedValue) { this.refresh(); return; }
                            this.score = data.score; this.partial = data.partial; this.pending = false; this.strengthUnavailable = false;
                        };
                        worker.onerror = () => {
                            if (!alive || this.worker !== worker) return;
                            this.stopStrength(); this.strengthUnavailable = true;
                        };
                    }
                    this.worker.postMessage({ id, value: input.value });
                } catch { this.stopStrength(); this.strengthUnavailable = true; }
            }, 180);
        };
        this.resetVisibility = () => { this.visible = false; this.requiredError = false; serverInvalid = false; this.strengthUnavailable = false; this.refresh(); };
        this.restore = event => {
            if (event.persisted) { input.value = ''; this.visible = false; this.requiredError = false; serverInvalid = false; this.strengthUnavailable = false; }
            this.refresh();
        };
        for (const event of ['input', 'change', 'focusin', 'focusout']) form?.addEventListener(event, this.refresh);
        form?.addEventListener('password-reset', this.resetVisibility);
        window.addEventListener('pageshow', this.restore);
        this.disposePolicy = () => { alive = false; observedValue = ''; this.stopStrength(); };
        this.invalid = event => {
            if (!config.newPassword && !config.confirmation) return;
            event.preventDefault();
            this.requiredError = true;
            this.refresh();
            queueMicrotask(() => { if (form?.querySelector('input:invalid, select:invalid, textarea:invalid') === input) input.focus(); });
        };
        input.addEventListener('invalid', this.invalid);
        if (config.newPassword) {
            import('./password-policy-client').then(module => { if (alive) { policy = module; this.refresh(); } }).catch(() => { /* Server validation stays authoritative. */ });
            if (input.getAttribute('aria-invalid') === 'true' && !input.disabled) this.$nextTick(() => { input.focus(); input.scrollIntoView({ block: 'center' }); });
        }
        this.$nextTick(this.refresh);
    },
    destroy() {
        this.disposePolicy?.();
        this.input.removeEventListener('invalid', this.invalid);
        if (config.newPassword || config.confirmation) this.input.setCustomValidity('');
        for (const event of ['input', 'change', 'focusin', 'focusout']) this.form?.removeEventListener(event, this.refresh);
        this.form?.removeEventListener('password-reset', this.resetVisibility);
        window.removeEventListener('pageshow', this.restore);
    },
    toggle() {
        const input = this.input;
        const start = input.selectionStart, end = input.selectionEnd;
        this.visible = !this.visible;
        this.$nextTick(() => { input.focus(); try { input.setSelectionRange(start, end); } catch {} });
    },
    config,
});
