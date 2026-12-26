import { copyPassword } from './password-field.js';

export const secondsRemaining = (expires, serverNow, elapsedMs) => Math.max(0, Math.ceil(expires - serverNow - Math.max(0, elapsedMs) / 1000));

export const clearSecrets = root => {
    root.querySelectorAll('input[type=password], [data-password-field] input, [data-mfa-code], [data-mfa-secret], [data-mfa-recovery]').forEach(input => {
        input.value = ''; input.defaultValue = ''; input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const forms = root.matches?.('form') ? [root] : root.querySelectorAll('form');
    forms.forEach(form => form.dispatchEvent(new Event('password-reset', { bubbles: true })));
};

export function mfaCountdown({ expires, now }) {
    return {
        remaining: Math.max(0, expires - now), timer: null, started: 0,
        get expired() { return this.remaining <= 0; },
        get time() { return Math.floor(this.remaining / 60) + ':' + String(this.remaining % 60).padStart(2, '0'); },
        init() {
            this.started = performance.now();
            this.update = () => {
                this.remaining = secondsRemaining(expires, now, performance.now() - this.started);
                if (this.expired && !this.announced) { this.announced = true; window.dispatchEvent(new Event('mfa-expired')); }
            };
            this.update();
            this.timer = setInterval(this.update, 500);
            document.addEventListener('visibilitychange', this.update);
        },
        destroy() { clearInterval(this.timer); document.removeEventListener('visibilitychange', this.update); },
    };
}

export function mfaCodeMode(initial = false) {
    return {
        recovery: initial, modeChanged: false, root: null,
        init() { this.root = this.$el; },
        changeMode() {
            this.root.querySelectorAll('[data-mfa-code], [data-mfa-recovery]').forEach(input => { input.value = ''; input.setCustomValidity(''); input.setAttribute('aria-invalid','false'); });
            this.recovery = !this.recovery; this.modeChanged = true;
            this.root.dispatchEvent(new CustomEvent('mfa-mode-changed', { bubbles: true }));
            this.$nextTick(() => this.root.querySelector(this.recovery ? '[data-mfa-recovery]' : '[data-mfa-code]')?.focus());
        },
    };
}

export function mfaCopy() {
    return {
        notice: '', copying: false, generation: 0,
        async copy(input) {
            const generation = ++this.generation; this.copying = true;
            const current = () => generation === this.generation && input?.isConnected && Boolean(input.value);
            const result = await copyPassword(input, current);
            if (!current()) return;
            this.notice = result?.includes('vágólapra') ? 'A bizalmas adatot a vágólapra másoltuk.' : 'A másolás nem sikerült. Jelöld ki és másold kézzel a megjelenített adatot.';
            this.copying = false;
        },
        resetCopy() { this.generation++; this.notice = ''; this.copying = false; },
    };
}

// Reuse the controls' existing HTML constraints, including disabled inactive MFA fields.
// Return only readiness metadata; never keep password or factor values in component state.
export function securityFormReadiness(form) {
    if (!form) return { ready: false, message: 'Töltsd ki a kötelező mezőket.' };
    const invalid = Array.from(form.elements).find(field => field.willValidate && !field.validity.valid);
    if (!invalid) return { ready: true, message: 'A szükséges mezők kitöltve. Az adatokat beküldéskor a szerver ellenőrzi.' };
    const message = invalid.name === 'current_password' ? 'Add meg a jelenlegi jelszavadat.'
        : invalid.matches('[data-mfa-code]') ? 'Adj meg egy hatjegyű hitelesítőkódot.'
        : invalid.matches('[data-mfa-recovery]') ? 'Add meg a teljes helyreállítási kódot a mentett formátumban.'
        : invalid.type === 'checkbox' ? 'Jelöld be a művelet megerősítését.' : 'Ellenőrizd a kötelező mezőket.';
    return { ready: false, message };
}

export function securityDialog(config) {
    return {
        saving: false, uncertain: false, errors: [], feedbackType: 'error', fieldErrors: {}, issuedCodes: [], returnFocus: null, generation: 0, root: null, controller: null,
        ready: false, handledCloses: 0, readinessMessage: 'Töltsd ki a kötelező mezőket, és erősítsd meg a műveletet.',
        init() {
            this.root = this.$el;
            if (config.validate) {
                this.refreshReadiness = () => this.$nextTick(() => this.updateReadiness());
                for (const event of ['input', 'change', 'focusin', 'focusout', 'reset', 'mfa-mode-changed']) this.root.addEventListener(event, this.refreshReadiness);
                this.refreshReadiness();
            }
            this.onRestore = event => { if (event.type === 'pagehide' || event.persisted) {
                this.clear();
                if (this.$refs.dialog.open) { this.handledCloses++; this.$refs.dialog.close(); }
            } };
            window.addEventListener('pagehide', this.onRestore);
            window.addEventListener('pageshow', this.onRestore);
            if (config.show) this.$nextTick(() => this.open());
        },
        destroy() { this.generation++; this.controller?.abort(); window.removeEventListener('pagehide', this.onRestore); window.removeEventListener('pageshow', this.onRestore);
            if (this.refreshReadiness) for (const event of ['input', 'change', 'focusin', 'focusout', 'reset', 'mfa-mode-changed']) this.root.removeEventListener(event, this.refreshReadiness);
        },
        updateReadiness() {
            if (!config.validate || !this.root?.isConnected) return;
            const state = securityFormReadiness(this.root.querySelector('form'));
            this.ready = state.ready; this.readinessMessage = state.message;
        },
        open() {
            if (this.$refs.dialog.open) return;
            const others = [...document.querySelectorAll('dialog[data-security-dialog][open]')];
            // Ask the owning component synchronously; its aria-busy DOM binding can lag a tick.
            for (const dialog of others) if (!dialog.dispatchEvent(new Event('security-dialog-dismiss', { cancelable: true }))) return;
            this.clear();
            this.returnFocus = this.root.querySelector('button'); this.$refs.dialog.showModal();
            this.refreshReadiness?.();
        },
        clear() {
            this.generation++;
            this.controller?.abort();
            clearSecrets(this.root); this.root.querySelector('form')?.reset();
            window.dispatchEvent(new CustomEvent('mfa-clear', { detail: { root: this.root } }));
            this.issuedCodes = []; this.errors = []; this.feedbackType = 'error'; this.fieldErrors = {}; this.saving = false; this.uncertain = false;
            this.ready = false; this.refreshReadiness?.();
        },
        finishClose(restoreFocus = true) { const refresh = this.issuedCodes.length > 0; this.clear(); if (restoreFocus && !document.querySelector('dialog[data-security-dialog][open]')) this.returnFocus?.isConnected && this.returnFocus.focus(); if (refresh) window.location.reload(); },
        closed() {
            // Native close events are queued: an old one must not clear a newly reopened dialog.
            if (this.handledCloses > 0) { this.handledCloses--; return; }
            if (!this.$refs.dialog.open) this.finishClose();
        },
        dismiss(restoreFocus = true) {
            if (!this.$refs.dialog.open) return;
            this.handledCloses++; this.$refs.dialog.close(); this.finishClose(restoreFocus);
        },
        close() { if (!this.saving) this.dismiss(); },
        async submit(event) {
            event.preventDefault();
            if (this.saving || this.uncertain) return;
            const form = event.target;
            if (!form.reportValidity()) return;
            if (navigator.onLine === false) { this.feedbackType = 'warning'; this.errors = ['Nincs hálózati kapcsolat. A kérést nem küldtük el.']; return; }
            this.saving = true; this.errors = []; this.feedbackType = 'error'; this.fieldErrors = {};
            const generation = ++this.generation;
            const current = () => generation === this.generation && this.root.isConnected;
            const controller = new AbortController(); this.controller = controller;
            const timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', signal: controller.signal, headers: { Accept: 'application/json' } });
                if (!current()) return;
                if (response.status === 422) {
                    const data = await response.json(); if (!current()) return;
                    this.fieldErrors = data.errors ?? {}; this.errors = Object.values(this.fieldErrors).flat();
                    clearSecrets(form); this.$nextTick(() => this.$refs.feedback?.focus());
                } else if (response.ok && response.headers.get('content-type')?.includes('application/json')) {
                    const data = await response.json(); if (!current()) return;
                    clearSecrets(form);
                    if (Array.isArray(data.codes) && data.codes.length === 10) { this.issuedCodes = data.codes; this.$nextTick(() => this.root.querySelector('[data-recovery-list]')?.focus()); }
                    else if (data.redirect) window.location.assign(data.redirect);
                    else throw new Error('Uncertain response');
                } else if ([401,403,419,429].includes(response.status)) {
                    clearSecrets(form);
                    this.feedbackType = response.status === 403 ? 'error' : response.status === 401 ? 'info' : 'warning';
                    this.errors = [response.status === 429 ? 'Túl sok próbálkozás. Várj egy percet, majd próbáld újra.' : 'Új bejelentkezés vagy friss jogosultságellenőrzés szükséges. Frissítsd az oldalt.'];
                    this.uncertain = response.status !== 429;
                } else throw new Error('Uncertain response');
            } catch {
                if (!current()) return;
                clearSecrets(form); this.uncertain = true; this.feedbackType = 'warning';
                this.errors = ['A kérés eredménye nem állapítható meg. Ellenőrizd a fiók állapotát az oldal frissítésével. A műveletet nem küldjük be újra automatikusan.'];
            } finally { clearTimeout(timeout); if (current()) this.saving = false; }
        },
    };
}
