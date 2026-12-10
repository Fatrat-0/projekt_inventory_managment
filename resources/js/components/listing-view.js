export default (page, state = {}) => {
    const account = () => document.body.dataset.listingUser || 'guest';
    const key = preference => `inventory.user.${account()}.${page}.${preference}`;
    const preference = (name, productKey) => {
        const current = localStorage.getItem(key(name));
        if (current !== null) return current;
        const legacy = localStorage.getItem(`inventory.${page}.${name}`)
            ?? (page === 'products' ? localStorage.getItem(productKey) : null);
        if (legacy === null) return null;
        const ownerKey = 'inventory.legacyPreferencesOwner';
        const owner = localStorage.getItem(ownerKey);
        if (owner !== null && owner !== account()) return null;
        localStorage.setItem(ownerKey, account());
        return legacy;
    };
    return {
        viewMode: 'table',
        defaultView: 'table',
        hasPreferredView: false,
        cols: {},
        columnOptions: [],
        init() {
            this.updateDefaultView();
            try {
                const stored = preference('view', 'productViewMode');
                const saved = { list: 'table', kanban: 'cards' }[stored] ?? stored;
                if (['table', 'cards'].includes(saved)) {
                    this.viewMode = saved;
                    this.hasPreferredView = true;
                }
            } catch { /* Browsing remains usable when storage is unavailable. */ }
        },
        updateDefaultView() {
            if (!this.hasPreferredView) this.viewMode = matchMedia('(min-width: 768px)').matches ? this.defaultView : 'cards';
        },
        configureColumns(options) {
            this.columnOptions = options;
            const cols = Object.fromEntries(options.map(option => [option.key, option.defaultVisible ?? true]));
            try {
                const raw = preference('columns', 'productColumns');
                const saved = JSON.parse(raw ?? '{}');
                if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
                    for (const option of options) {
                        if (option.required) continue;
                        if (typeof saved[option.key] === 'boolean') {
                            cols[option.key] = saved[option.key];
                        } else if (option.standaloneFields && Object.keys(option.fields).some(field => typeof saved[field] === 'boolean')) {
                            // Keep explicit individual choices when a new compact alternative is introduced.
                            cols[option.key] = false;
                        } else if (option.fields && Object.keys(option.fields).every(field => saved[field] === false)) {
                            // Hide a merged column only if every one of its previous fields was hidden.
                            cols[option.key] = false;
                        }
                    }
                }
                // Compact alternatives and their individual fields are mutually exclusive.
                for (const option of options.filter(item => item.standaloneFields)) {
                    const fields = Object.keys(option.fields);
                    if (cols[option.key] && saved?.[option.key] === true && !fields.some(field => saved?.[field] === true)) {
                        for (const field of fields) cols[field] = false;
                    } else if (fields.some(field => cols[field] === true)) cols[option.key] = false;
                }
            } catch { /* Ignore blocked storage and obsolete or damaged preferences. */ }
            this.cols = cols;
            this.$watch('cols', value => {
                try { localStorage.setItem(key('columns'), JSON.stringify(value)); } catch {}
            });
        },
        columnVisible(key) { return this.cols[key] !== false; },
        visibleColumnCount() { return this.columnOptions.filter(option => this.columnVisible(option.key)).length; },
        setColumn(key, visible) {
            const option = this.columnOptions.find(option => option.key === key);
            if (option && !option.required && typeof visible === 'boolean') {
                this.cols[key] = visible;
                if (visible) {
                    if (option.standaloneFields) for (const field of Object.keys(option.fields)) this.cols[field] = false;
                    for (const group of this.columnOptions.filter(item => item.standaloneFields)) {
                        if (Object.hasOwn(group.fields,key)) this.cols[group.key] = false;
                    }
                }
            }
        },
        resetColumns() { this.cols = Object.fromEntries(this.columnOptions.map(option => [option.key, option.defaultVisible ?? true])); },
        closeMenus(preserveColumns = false) {
            this.$root.querySelectorAll('[popover]').forEach(menu => {
                if (preserveColumns && menu.hasAttribute('data-listing-columns-panel')) return;
                if (menu.matches(':popover-open')) menu.hidePopover();
            });
        },
        setView(mode) {
            if (!['table', 'cards'].includes(mode)) return;
            this.closeMenus();
            this.hasPreferredView = true;
            this.viewMode = mode;
            try { localStorage.setItem(key('view'), mode); } catch {}
        },
        ...state,
    };
};
