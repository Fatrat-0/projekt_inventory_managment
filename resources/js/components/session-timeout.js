import { operationKey as coordinationId } from './transfer-intent-submission.js';

export function timeoutView(state, serverNow, acknowledgement = null) {
    const idle = state.idle - serverNow, absolute = state.absolute - serverNow;
    const idleSoon = idle <= state.idle_warning;
    const absoluteSoon = absolute <= state.absolute_warning;
    const canRenew = idle > 0 && absolute > 0 && state.idle < state.absolute
        && Number.isFinite(state.idle_seconds) && Math.min(serverNow + state.idle_seconds, state.absolute) > state.effective;
    const kind = absoluteSoon ? 'absolute' : 'idle';
    const mode = absoluteSoon ? (canRenew ? 'overlap' : 'absolute') : 'idle';
    const remaining = Math.max(0, Math.ceil(state.effective - serverNow));
    const warning = idleSoon || absoluteSoon;
    const acknowledged = acknowledgement?.absolute === state.absolute;
    const idleAcknowledged = acknowledged && acknowledgement.idle === state.idle && acknowledgement.idle_warning === true;
    const prompt = warning && (!absoluteSoon || !acknowledged || (canRenew && idleSoon && !idleAcknowledged));
    const format = seconds => { const n=Math.max(0,Math.ceil(seconds));return `${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`; };
    return { kind, mode, canRenew, prompt, acknowledged, remaining, warning, idleSoon, idleEarlier: idle < absolute, absoluteSoon,
        idleCountdown: format(idle), absoluteCountdown: format(absolute), countdown: format(remaining) };
}

export default initial => ({
    state: initial, anchor: 0, server: initial.server_now, sequence: 0, busy: false, ended: false, controller: null,
    kind: '', mode: 'idle', countdown: '', idleCountdown: '', absoluteSoon: false, canRenew: false, prompt: false, acknowledgement: null, banner: '', error: '', acknowledged: false, warning: false, checking: false, stale: false,
    lastActivity: -Infinity, lastStatus: 0, pendingInput: false, pendingVerification: false, lastSubmit: -Infinity,
    init() {
        this.root = this.$el;
        this.anchor = performance.now(); this.id = coordinationId(); this.cleanups = [];
        this.wall = Date.now(); this.lastTick = performance.now();
        this.dialog = this.root.querySelector('dialog');
        this.channelName = `session-timeout:${this.state.scope}`;
        this.leaseKey = `${this.channelName}:lease`;
        this.ackKey = `${this.channelName}:ack`;
        this.readAcknowledgement();
        try { this.channel = new BroadcastChannel(this.channelName); this.channel.onmessage = event => this.receive(event.data); } catch {}
        const listen = (target, type, fn, options) => { target.addEventListener(type, fn, options); this.cleanups.push(() => target.removeEventListener(type, fn, options)); };
        listen(window, 'storage', event => { if (event.key === 'session-timeout-signal' && event.newValue) { try { const data = JSON.parse(event.newValue); if (data.scope === this.state.scope) this.receive(data); } catch {} } });
        const interaction = event => {
            if (!event.isTrusted || this.ended || this.root.contains(event.target) || this.dialog?.open || (this.warning && this.kind !== 'absolute') || document.visibilityState === 'hidden') return;
            // A real document navigation is already activity on the server.
            // Do not race a redundant POST against the browser cancelling fetch.
            if (event.type === 'click' && this.navigationLink(event)) return;
            if (event.type === 'input' || event.type === 'change' || event.target.closest('button,a,input,select,textarea,[role="button"]')) {
                this.pendingInput = true; this.sendActivity();
            }
        };
        for (const type of ['input', 'change', 'click']) listen(document, type, interaction, true);
        listen(document, 'submit', event => {
            if (this.root.contains(event.target)) return;
            if (this.ended || this.checking) { event.preventDefault(); event.stopImmediatePropagation(); return; }
            this.lastSubmit = performance.now();
        }, true);
        listen(document, 'click', event => {
            if ((this.ended || this.checking) && !this.root.contains(event.target) && event.target.closest('a,button,input,select,textarea')) { event.preventDefault(); event.stopImmediatePropagation(); }
        }, true);
        listen(document, 'click', event => {
            if (this.navigationLink(event)) queueMicrotask(() => { if (!event.defaultPrevented) this.leave(); });
        });
        listen(document, 'submit', event => {
            if (event.target.target && event.target.target !== '_self') return;
            queueMicrotask(() => { if (!event.defaultPrevented) this.leave(); });
        });
        listen(document, 'visibilitychange', () => { if (document.visibilityState === 'visible') this.verify(); else this.release(); });
        listen(window, 'focus', () => { if (performance.now() - this.lastStatus > 5000) this.verify(); });
        listen(window, 'online', () => this.verify(true));
        listen(window, 'pageshow', event => { this.suspended = false; this.leaving = false; clearTimeout(this.navigationTimer); if (event.persisted) this.verify(true); });
        listen(window, 'pagehide', () => { this.suspended = true; ++this.sequence; this.controller?.abort(); this.busy = false; this.checking = true; this.pendingInput = false; this.pendingVerification = false; this.release(); });
        this.timer = setInterval(() => this.tick(), 1000);
        this.tick();
        if (initial.server_now - (initial.idle - initial.idle_seconds) < 2) this.signal('changed');
    },
    navigationLink(event) {
        const link = event.target.closest?.('a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hasAttribute('download') || (link.target && link.target !== '_self')) return false;
        const url = new URL(link.href, location.href);
        return ['http:', 'https:'].includes(url.protocol) && (url.origin !== location.origin || url.pathname !== location.pathname || url.search !== location.search);
    },
    leave() {
        if (this.suspended || this.leaving) return;
        this.leaving = true; ++this.sequence; this.controller?.abort(); this.busy = false; this.pendingInput = false;
        // A cancelled beforeunload prompt or failed navigation can keep this page.
        // Only a read may resolve an uncertain activity result; never replay POST.
        this.navigationTimer = setTimeout(() => { if (!this.suspended) { this.leaving = false; this.verify(true); } }, 8000);
    },
    now() { return this.server + (performance.now() - this.anchor) / 1000; },
    leader() {
        if (document.visibilityState !== 'visible') return false;
        if (navigator.locks && !this.noLocks) {
            if (!this.acquiring && !this.holding) {
                this.acquiring = true;
                navigator.locks.request(this.channelName, { ifAvailable: true }, async lock => {
                    this.acquiring = false;
                    if (!lock || this.suspended || document.visibilityState !== 'visible') return;
                    this.holding = true;
                    await new Promise(resolve => { this.unlock = resolve; });
                    this.holding = false; this.unlock = null;
                }).catch(() => { this.acquiring = false; this.noLocks = true; });
            }
            return Boolean(this.holding);
        }
        try {
            const lease = JSON.parse(localStorage.getItem(this.leaseKey) || 'null');
            const duration = this.state.status_interval * 2000;
            if (lease && lease.id !== this.id && lease.until > Date.now() && lease.until < Date.now() + duration + 10000) return false;
            if (!lease || lease.id !== this.id || lease.until < Date.now() + duration / 2) localStorage.setItem(this.leaseKey, JSON.stringify({ id: this.id, until: Date.now() + duration }));
        } catch { /* Without browser storage each visible tab uses the bounded status interval. */ }
        return true;
    },
    release() { this.unlock?.(); try { if (JSON.parse(localStorage.getItem(this.leaseKey) || 'null')?.id === this.id) localStorage.removeItem(this.leaseKey); } catch {} },
    signal(type) {
        const message = { type, scope: this.state.scope, nonce: coordinationId() };
        if (this.channel) this.channel.postMessage(message);
        else try { localStorage.setItem('session-timeout-signal', JSON.stringify(message)); localStorage.removeItem('session-timeout-signal'); } catch {}
    },
    receive(message) {
        if (this.suspended) return;
        if (message?.scope !== this.state.scope || !['changed', 'logout', 'acknowledged'].includes(message.type)) return;
        if (this.busy) this.pendingVerification = true;
        else this.verify(true);
    },
    accept(data, elapsed = 0, renewed = false) {
        if (this.stale) return;
        if (data.scope !== this.state.scope || !['idle','absolute','effective','server_now'].every(key => Number.isFinite(data[key]))) { this.stop('Ez az oldal egy korábbi munkamenethez tartozik. Frissítsd az oldalt.'); return; }
        this.state = data; this.server = data.server_now + elapsed / 1000; this.anchor = performance.now();
        this.readAcknowledgement();
        if (renewed && timeoutView(this.state,this.now()).absoluteSoon) this.rememberAcknowledgement();
        this.ended = false; this.error = ''; this.checking = false;
        for (const [field, selector] of Object.entries({ idle: '[data-security-idle]', absolute: '[data-security-absolute]', effective: '[data-security-effective]', reason: '[data-security-reason]' })) {
            const element = document.querySelector(selector);
            if (element) element.textContent = typeof data.presentation?.[field] === 'string' ? data.presentation[field] : 'Nem állapítható meg';
        }
        this.render();
    },
    stop(message) {
        this.ended = true; this.checking = false; this.error = ''; this.banner = message;
        if (this.dialog.open) this.dialog.close();
        document.querySelector('main')?.setAttribute('inert', '');
    },
    async request(activity = false, explicit = false) {
        if (this.busy || this.leaving || this.suspended) return;
        const restoreActionFocus = activity || Boolean(this.error);
        const id = ++this.sequence, started = performance.now(); this.controller?.abort();
        const controller = new AbortController(); this.controller = controller;
        const timeout = setTimeout(() => controller.abort(), 8000);
        if (activity) this.busy = true;
        this.lastStatus = started;
        try {
            const response = await fetch(activity ? this.root.dataset.activityUrl : this.root.dataset.statusUrl, {
                method: activity ? 'POST' : 'GET', cache: 'no-store', credentials: 'same-origin', signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Session-Page': this.state.scope,
                    ...(activity ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } : {}) },
                ...(activity ? { body: JSON.stringify({ continue: explicit }) } : {}),
            });
            if (id !== this.sequence) return;
            if ([401,403,409,419].includes(response.status)) {
                const data = await response.json().catch(() => ({}));
                if (id !== this.sequence) return;
                if ([409,419].includes(response.status)) this.stale = true;
                this.stop(response.status === 419 ? 'Az oldal biztonsági adatai megváltoztak. A folytatáshoz frissítsd az oldalt.' : (data?.message || 'A munkameneted megszűnt. Kérjük, jelentkezz be újra.'));
                if (!this.stale && this.root.dataset.loginUrl) window.location.assign(this.root.dataset.loginUrl);
                return;
            }
            if (!response.ok) throw new Error('unavailable');
            const data = await response.json(); if (id !== this.sequence) return;
            this.accept(data, performance.now() - started, activity && explicit);
            if (!this.ended) document.querySelector('main')?.removeAttribute('inert');
            if (activity) this.signal('changed');
        } catch {
            if (id === this.sequence && !this.leaving && !this.suspended) {
                this.checking = true;
                this.error = activity ? 'A folytatás eredménye nem ellenőrizhető. Ellenőrizd az állapotot; a kérést nem küldtük újra.' : 'A munkamenet állapota nem ellenőrizhető. Ellenőrizd a hálózati kapcsolatot.';
                this.banner = this.error;
            }
        } finally {
            clearTimeout(timeout);
            if (id === this.sequence) {
                this.busy = false;
                if (restoreActionFocus && this.dialog?.open) this.focusAvailableAction(id);
                if (this.pendingVerification && !this.suspended && !this.stale) {
                    this.pendingVerification = false;
                    queueMicrotask(() => { if (!this.suspended && this.sequence === id) this.verify(true); });
                }
            }
        }
    },
    verify(force = false) {
        if (this.suspended || this.leaving || this.busy || (!force && performance.now() - this.lastStatus < 3000)) return;
        // A periodic read of a still-valid page is not an uncertain state. Do
        // block writes when restoring a hidden/cached page or resolving failure.
        this.checking = this.checking || this.ended || Boolean(this.error); return this.request();
    },
    sendActivity() {
        if (!this.pendingInput || this.dialog?.open || this.checking || this.leaving || this.suspended || this.busy || this.ended || (this.warning && this.kind !== 'absolute') || performance.now() - this.lastActivity < this.state.activity_interval * 1000) return;
        this.pendingInput = false; this.lastActivity = performance.now(); this.request(true);
    },
    extend() { if (!this.busy && !this.ended && timeoutView(this.state,this.now()).canRenew) { this.pendingInput = false; this.lastActivity = performance.now(); return this.request(true, true); } },
    readAcknowledgement() {
        try {
            const value=JSON.parse(localStorage.getItem(this.ackKey));
            this.acknowledgement=typeof value==='number'?{absolute:value}:value;
        } catch { /* Optional, non-authoritative presentation preference only. */ }
    },
    rememberAcknowledgement() {
        const view=timeoutView(this.state,this.now());
        this.acknowledgement={absolute:this.state.absolute,idle:this.state.idle,idle_warning:view.canRenew && view.idleSoon};
        try { localStorage.setItem(this.ackKey,JSON.stringify(this.acknowledgement)); } catch {}
    },
    acknowledge() {
        this.pendingInput = false;
        this.rememberAcknowledgement();
        this.signal('acknowledged'); this.dialog.close(); this.render();
    },
    prepareLogout(event) {
        if (document.querySelector('[data-form-dirty="true"]') && !confirm('A nem mentett módosítások elveszhetnek. Biztosan kijelentkezel?')) { event.preventDefault(); return; }
        this.signal('logout');
    },
    render() {
        const previousMode=this.mode;
        const view = timeoutView(this.state, this.now(), this.acknowledgement); Object.assign(this, view);
        if (this.ended) return;
        if (!view.remaining) {
            this.stop('A munkamenet állapotának ellenőrzése folyamatban…');
            this.verify(true); return;
        }
        if (!this.warning) { this.banner = this.error; this.acknowledged = false; if (this.dialog.open) this.dialog.close(); return; }
        const other = [...document.querySelectorAll('dialog[open],[data-common-modal]')].some(el => el !== this.dialog && getComputedStyle(el).display !== 'none');
        const pending = document.querySelector('[aria-busy="true"]') || performance.now() - this.lastSubmit < 30000;
        if (!this.prompt) {
            this.banner = this.error;
            if (this.dialog.open) this.dialog.close();
        } else if (other || pending) {
            this.banner = this.error || `${this.kind === 'absolute' ? 'Hamarosan újra be kell jelentkezned' : 'Hamarosan lejár a munkameneted'}. A figyelmeztetés az aktuális művelet befejezése után jelenik meg.`;
        } else {
            this.banner = this.error;
            if (!this.dialog.open && document.visibilityState === 'visible') {
                // Edits queued before the blocking warning are not an implicit continuation.
                this.pendingInput = false;
                this.dialog.showModal();
                this.focusPrimary();
            } else if (previousMode!==this.mode) this.focusPrimary();
        }
    },
    focusPrimary() {
        this.$nextTick(() => requestAnimationFrame(() => {
            if (this.dialog.open && !this.suspended && !this.leaving) this.dialog.querySelector(`[data-timeout-primary][data-timeout-kind="${this.mode}"]`)?.focus({ preventScroll: true });
        }));
    },
    focusAvailableAction(sequence) {
        this.$nextTick(() => requestAnimationFrame(() => {
            if (sequence !== this.sequence || !this.dialog?.open || this.suspended || this.leaving || this.busy || this.ended) return;
            const usable = element => element && element !== this.dialog && this.dialog.contains(element)
                && !element.disabled && element.getClientRects().length && getComputedStyle(element).visibility !== 'hidden';
            // Preserve a deliberate focus on another usable action. A normal
            // background status read must never move focus or scroll the warning.
            if (usable(document.activeElement)) return;
            const action = this.dialog.querySelector(this.error ? '[data-timeout-verify]' : `[data-timeout-primary][data-timeout-kind="${this.mode}"]`);
            if (!usable(action)) return;
            action.focus({ preventScroll: true });
            action.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }));
    },
    tick() {
        if (this.suspended || this.leaving) return;
        const mono = performance.now(), wall = Date.now();
        if (Math.abs((wall - this.wall) - (mono - this.lastTick)) > 15000) { this.checking = true; this.verify(true); }
        this.wall = wall; this.lastTick = mono;
        this.render();
        if (!this.ended) {
            this.sendActivity();
            if (this.leader() && performance.now() - this.lastStatus >= this.state.status_interval * 1000) this.verify();
        }
    },
    destroy() { this.suspended = true; ++this.sequence; clearInterval(this.timer); clearTimeout(this.navigationTimer); this.controller?.abort(); this.channel?.close(); this.release(); this.cleanups.forEach(remove => remove()); },
});

