import rowActions from './row-actions';

// Keep native popover positioning and dismissal; checkboxes use ordinary Tab/Space navigation.
export default () => ({
    ...rowActions(),
    items() { return [...this.$refs.menu.querySelectorAll('input:not(:disabled), button:not(:disabled)')]; },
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
    },
    refreshPosition() {
        this.$nextTick(() => this.position());
    },
});
