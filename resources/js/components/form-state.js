// Only traditional HTML POST forms use this helper. Business workflows keep their own state machines.
export default (initial = {}) => {
    let form, baseline;
    const cleanups = [];
    const normalize = (name, value) => {
        const input = form.elements.namedItem(name);
        if (input?.type === 'password') return Boolean(value);
        const text = String(value ?? '').trim();
        if (input?.type !== 'number' || !/^-?\d+(\.\d+)?$/.test(text)) return text;
        // Compare equivalent decimal representations without converting or rounding the submitted number.
        return text.replace(/^(-?)0+(?=\d)/, '$1').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '').replace(/^-0$/, '0');
    };
    const snapshot = () => JSON.stringify(Object.keys(initial).map(name => {
        const input = form.elements.namedItem(name);
        if (input?.validity?.badInput) return 'invalid-number-input';
        return normalize(name, input?.disabled ? null : (input?.type === 'checkbox' ? (input.checked ? input.value : '') : input?.value));
    }));
    const listen = (target, event, handler) => {
        target.addEventListener(event, handler);
        cleanups.push(() => target.removeEventListener(event, handler));
    };
    return {
        dirty: false,
        submitting: false,
        init() {
            form = this.$el;
            baseline = JSON.stringify(Object.entries(initial).map(([name, value]) => normalize(name, value)));
            const update = () => { this.dirty = snapshot() !== baseline; form.dataset.formDirty = String(this.dirty); };
            const changed = () => { update(); this.$nextTick(update); };
            listen(form, 'input', changed);
            listen(form, 'change', changed);
            listen(form, 'item-selected', () => this.$nextTick(update));
            listen(form, 'reset', () => this.$nextTick(update));
            listen(form, 'submit', event => {
                if (event.defaultPrevented) return;
                if (this.submitting) return event.preventDefault();
                this.submitting = true;
                queueMicrotask(() => { if (event.defaultPrevented) this.submitting = false; });
            });
            listen(window, 'beforeunload', event => {
                update();
                if (!this.dirty || this.submitting) return;
                event.preventDefault();
                event.returnValue = '';
            });
            listen(window, 'pageshow', event => {
                if (!event.persisted) return;
                this.submitting = false;
                for (const input of form.querySelectorAll('input[type="password"]')) input.value = '';
                update();
            });
            update();
        },
        destroy() { cleanups.splice(0).forEach(remove => remove()); },
    };
};
