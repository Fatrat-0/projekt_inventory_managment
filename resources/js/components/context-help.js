let active = null;
let installed = false;
let pointer = null;
let movedEvent = null;

// Reuse the native top layer without making the parent auto-popover dismiss itself.
export default () => ({
    opened: false, pinned: false, ignoreFocus: false, timer: null, parent: null, parentChanged: null,
    init() {
        if (!installed) {
            installed = true;
            window.addEventListener('resize', () => active?.position());
            window.addEventListener('scroll', () => active?.position(), true);
            document.addEventListener('fullscreenchange', () => active?.position());
            document.addEventListener('pointermove', event => {
                movedEvent = !pointer || pointer.x !== event.clientX || pointer.y !== event.clientY ? event : null;
                pointer = { x: event.clientX, y: event.clientY };
            }, true);
            document.addEventListener('pointerdown', event => {
                pointer = { x: event.clientX, y: event.clientY };
                movedEvent = null;
                if (active && !active.$refs.trigger.contains(event.target) && !active.$refs.tip.contains(event.target)) active.close();
            }, true);
            document.addEventListener('focusin', event => {
                if (active && !active.$refs.trigger.contains(event.target) && !active.$refs.tip.contains(event.target)) active.close();
            });
            window.addEventListener('keydown', event => {
                if (event.key === 'Escape' && active) {
                    event.preventDefault(); event.stopImmediatePropagation(); active.close(true);
                }
            }, true);
        }
        this.parent = this.$refs.trigger.closest('[popover]');
        this.parentChanged = event => { if (event.target === this.parent) this.close(); };
        this.parent?.addEventListener('beforetoggle', this.parentChanged);
    },
    destroy() { this.close(); this.parent?.removeEventListener('beforetoggle', this.parentChanged); },
    hover(event) {
        // A newly positioned panel can produce enter/move events under a stationary cursor.
        // Open hover help only for actual pointer movement over its own trigger.
        if (event.pointerType !== 'touch' && event === movedEvent && this.$refs.trigger.contains(event.target)) this.show();
    },
    show() {
        clearTimeout(this.timer);
        if (this.ignoreFocus || (this.parent && !this.parent.matches(':popover-open'))) return false;
        if (active && active.$refs.trigger !== this.$refs.trigger) active.close();
        active = this;
        if (!this.$refs.tip.matches(':popover-open')) this.$refs.tip.showPopover();
        this.opened = true; this.position();
        return this.opened;
    },
    toggle() { if (this.pinned) this.close(); else if (this.show()) this.pinned = true; },
    later() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { if (!this.pinned && document.activeElement !== this.$refs.trigger && !this.$refs.trigger.matches(':hover') && !this.$refs.tip.matches(':hover')) this.close(); }, 120);
    },
    close(restoreFocus = false) {
        clearTimeout(this.timer);
        this.opened = false; this.pinned = false;
        if (active?.$refs.trigger === this.$refs.trigger) active = null;
        if (this.$refs.tip.matches(':popover-open')) this.$refs.tip.hidePopover();
        const ownsFocus = document.activeElement === this.$refs.trigger || this.$refs.tip.contains(document.activeElement);
        if (restoreFocus && ownsFocus) { this.ignoreFocus = true; this.$refs.trigger.focus({ preventScroll: true }); queueMicrotask(() => { this.ignoreFocus = false; }); }
    },
    changed(event) { if (event.target === this.$refs.tip && event.newState === 'closed') { clearTimeout(this.timer); this.opened = false; this.pinned = false; if (active?.$refs.trigger === this.$refs.trigger) active = null; } },
    position() {
        if (!this.opened) return;
        const anchor = this.$refs.trigger.getBoundingClientRect();
        if (!anchor.width || !anchor.height || anchor.bottom <= 0 || anchor.top >= innerHeight || anchor.right <= 0 || anchor.left >= innerWidth || (this.parent && !this.parent.matches(':popover-open'))) { this.close(); return; }
        const table = !this.parent && this.$refs.trigger.closest('[data-listing-table]');
        if (table) { const viewport = table.getBoundingClientRect(); if (anchor.right <= viewport.left || anchor.left >= viewport.right) { this.close(); return; } }
        if (this.parent) {
            const options = this.$refs.trigger.closest('[data-listing-column-options]');
            if (options) { const visible = options.getBoundingClientRect(); if (anchor.bottom < visible.top || anchor.top > visible.bottom) { this.close(); return; } }
        }
        const tip = this.$refs.tip;
        const below = Math.max(0, innerHeight - anchor.bottom - 12), above = Math.max(0, anchor.top - 12);
        tip.style.maxHeight = Math.max(24, Math.max(below, above)) + 'px';
        const bounds = tip.getBoundingClientRect();
        const up = bounds.height > below && above > below;
        const left = Math.max(8, Math.min(anchor.right - bounds.width, innerWidth - bounds.width - 8));
        const top = Math.max(8, Math.min(up ? anchor.top - bounds.height - 4 : anchor.bottom + 4, innerHeight - bounds.height - 8));
        Object.assign(tip.style, { left: left + 'px', top: top + 'px' });
    },
});
