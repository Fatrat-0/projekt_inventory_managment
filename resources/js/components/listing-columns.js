import rowActions from './row-actions';

// Keep native popover positioning and dismissal; checkboxes use ordinary Tab/Space navigation.
export default () => ({
    ...rowActions(),
    preparing(event) {
        if (event.target === this.$refs.menu) this.$refs.menu.removeAttribute('data-positioned');
    },
    changed(event) {
        if (event.target !== this.$refs.menu) return;
        this.open = event.newState === 'open';
        if (!this.open) return;
        this.position();
        if (this.$refs.menu.hasAttribute('data-positioned') && !this.$refs.menu.contains(document.activeElement)) {
            this.items()[0]?.focus({ preventScroll: true });
        }
    },
    // Initial focus belongs to a field control, not a help icon beside a required/disabled field.
    // Native Tab order still includes every information button.
    items() { return [...this.$refs.menu.querySelectorAll('input:not(:disabled), button:not(:disabled):not([data-context-help-trigger])')]; },
    position() {
        const menu = this.$refs.menu;
        if (!menu.matches(':popover-open')) return;
        const anchor = this.$refs.trigger.getBoundingClientRect();
        if (!anchor.width || !anchor.height || anchor.bottom <= 8 || anchor.top >= window.innerHeight - 8) {
            menu.hidePopover();
            return;
        }
        const options = this.$refs.options;
        const bounds = menu.getBoundingClientRect();
        const naturalHeight = bounds.height + options.scrollHeight - options.clientHeight;
        const below = Math.max(0, window.innerHeight - anchor.bottom - 12);
        const above = Math.max(0, anchor.top - 12);
        const useAbove = naturalHeight > below && (naturalHeight <= above || above > below);
        const chromeHeight = bounds.height - options.getBoundingClientRect().height;
        const viewportPanel = Math.max(above, below) < chromeHeight + 44;
        const available = viewportPanel ? window.innerHeight - 16 : (useAbove ? above : below);
        menu.style.maxHeight = available + 'px';
        const height = menu.getBoundingClientRect().height;
        const left = Math.max(8, Math.min(anchor.right - bounds.width, window.innerWidth - bounds.width - 8));
        const top = viewportPanel ? 8 : (useAbove ? anchor.top - height - 4 : anchor.bottom + 4);
        menu.dataset.placement = viewportPanel ? 'viewport' : (useAbove ? 'above' : 'below');
        Object.assign(menu.style, { left: left + 'px', top: top + 'px' });
        // Reveal only after measuring and placing the native popover, before initial focus.
        menu.setAttribute('data-positioned', '');
    },
    refreshPosition() {
        this.$nextTick(() => this.position());
    },
});
