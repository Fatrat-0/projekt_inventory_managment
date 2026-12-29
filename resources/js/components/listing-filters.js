export default function listingFilters() {
    return {
        open: false,
        form: null,
        trigger: null,
        fields: [],
        beforeSubmit: null,
        prepareData: null,
        applying: false,
        init() {
            this.form = this.$el.closest('form');
            this.trigger = this.form.querySelector('[aria-controls="' + this.$el.id + '"]');
            this.fields = [...this.$el.querySelectorAll('select[name], input[name]')].map(field => ({
                field, initial: field.value, checked: field.checked,
            }));
            this.beforeSubmit = event => {
                // Implicit Enter activates the form's first (search) submit button.
                // A submission originating inside the open panel must still apply its current values.
                this.applying = Boolean(event.submitter?.matches('[data-listing-filter-apply]'))
                    || (this.open && this.$el.contains(document.activeElement));
                setTimeout(() => { this.applying = false; }, 0);
            };
            this.prepareData = ({ formData }) => {
                if (this.applying) return;
                for (const { field, initial, checked } of this.fields) {
                    const value = field instanceof HTMLSelectElement
                        ? [...field.options].find(option => option.defaultSelected)?.value ?? initial
                        : initial;
                    if (field.disabled || ((field.type === 'checkbox' || field.type === 'radio') && !checked)) {
                        formData.delete(field.name);
                    } else {
                        formData.set(field.name, value);
                    }
                }
            };
            this.form.addEventListener('submit', this.beforeSubmit, true);
            this.form.addEventListener('formdata', this.prepareData);
        },
        resetFields() {
            for (const { field, initial, checked } of this.fields) {
                if (field instanceof HTMLSelectElement) {
                    field.selectedIndex = [...field.options].findIndex(option => option.defaultSelected);
                    if (field.selectedIndex < 0) field.selectedIndex = 0;
                } else if (field.type === 'checkbox' || field.type === 'radio') {
                    field.checked = checked;
                } else {
                    field.value = initial;
                    if (field.type === 'hidden') field.dispatchEvent(new CustomEvent('listing-filter-reset', { bubbles: true, detail: initial }));
                }
            }
        },
        toggle() {
            if (this.open) return this.close();
            this.open = true;
            this.trigger.setAttribute('aria-expanded', 'true');
            this.$nextTick(() => {
                if (this.open) this.$el.querySelector('select, input:not([type=hidden]), [data-listing-filter-apply]')?.focus({ preventScroll: true });
            });
        },
        close(focus = true) {
            if (!this.open) return;
            this.resetFields();
            this.open = false;
            this.trigger.setAttribute('aria-expanded', 'false');
            if (focus) this.trigger.focus({ preventScroll: true });
        },
        destroy() {
            this.form?.removeEventListener('submit', this.beforeSubmit, true);
            this.form?.removeEventListener('formdata', this.prepareData);
        },
    };
}
