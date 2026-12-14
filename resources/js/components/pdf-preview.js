export default (initial) => {
    let reloadTimer = null;
    let loadTimer = null;
    let revision = 0;
    let previousOverflow = null;
    let scroll = null;
    return {
        open: Boolean(initial.inline),
        settingsOpen: true,
        frameUrl: '',
        loading: false,
        error: '',
        frameRevision: 0,
        options: { ...initial.options },
        get hasContent() { return !(initial.contentBlocks?.length) || initial.contentBlocks.some(key => Boolean(this.options[key])); },
        init() { if (this.open) this.loadPreview(); },
        loadPreview() {
            const current = ++revision;
            this.frameRevision = current;
            clearTimeout(loadTimer);
            if (!this.open || !this.hasContent) { this.frameUrl = ''; this.loading = false; this.error = ''; return; }
            this.loading = true;
            this.error = '';
            this.frameUrl = '';
            this.$nextTick(() => {
                if (!this.open || current !== revision) return;
                this.frameUrl = this.previewUrl + '#zoom=page-width';
                loadTimer = setTimeout(() => { if (current === revision) this.failed(); }, 60000);
            });
        },
        loaded(event) {
            if (!this.open || !event.target.isConnected || event.target.dataset.previewRequest !== String(this.frameRevision) || event.target.src !== this.frameUrl) return;
            clearTimeout(loadTimer);
            // Same-origin error/login documents must not masquerade as a successful PDF preview.
            try {
                const doc = event.target.contentDocument;
                if (doc?.URL === 'about:blank') return;
                if (doc?.contentType === 'text/html') { this.failed(); return; }
            } catch { /* Native browser PDF viewers may isolate their document. */ }
            this.loading = false;
        },
        failed(event) {
            if (event && (!event.target.isConnected || event.target.dataset.previewRequest !== String(this.frameRevision))) return;
            clearTimeout(loadTimer); this.loading = false; this.error = 'Az előnézet nem tölthető be. Próbáld újra, vagy nyisd meg külön lapon.';
        },
        distributionChanged(detail) {
            if ('distribution_metric' in this.options) this.options.distribution_metric = detail.metric;
            if ('distribution_group' in this.options) this.options.distribution_group = detail.group;
            this.updateOptions();
        },
        flowChanged(keys) {
            if (!('flow_external_in' in this.options)) return;
            for (const key of Object.keys(this.options).filter(key => key.startsWith('flow_'))) this.options[key] = keys.includes(key.slice(5));
            this.updateOptions();
        },
        get downloadUrl() {
            const url = new URL(initial.url);
            url.searchParams.delete('preview');
            for (const [key, value] of Object.entries(this.options)) url.searchParams.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : value);
            return url.toString();
        },
        get previewUrl() {
            const url = new URL(this.downloadUrl);
            url.searchParams.set('preview', '1');
            return url.toString();
        },
        updateOptions() {
            for (const [key, trigger] of Object.entries(initial.forceWhen ?? {})) {
                if (this.options[trigger]) this.options[key] = true;
            }
            clearTimeout(reloadTimer);
            // Invalidate immediately, before the debounce. A previous frame cannot report success for new options.
            this.frameRevision = ++revision;
            clearTimeout(loadTimer);
            this.frameUrl = '';
            this.error = '';
            this.loading = this.open && this.hasContent;
            reloadTimer = setTimeout(() => {
                if (this.open) this.loadPreview();
            }, 200);
        },
        resetOptions() { this.options = { ...initial.options }; this.updateOptions(); },
        toggleSettings() {
            this.settingsOpen = !this.settingsOpen;
            this.$nextTick(() => this.$refs.settingsToggle.focus({ preventScroll: true }));
        },
        show() {
            if (this.open) return;
            scroll = [window.scrollX, window.scrollY];
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            this.$refs.dialog.showModal();
            this.open = true;
            this.loadPreview();
        },
        closed() {
            revision++;
            clearTimeout(reloadTimer);
            clearTimeout(loadTimer);
            this.open = false;
            this.frameUrl = '';
            this.loading = false;
            this.error = '';
            if (previousOverflow !== null) { document.body.style.overflow = previousOverflow; previousOverflow = null; }
            this.$refs.trigger?.focus({preventScroll:true});
            if (scroll) { window.scrollTo(...scroll); scroll = null; }
        },
        destroy() {
            revision++; clearTimeout(reloadTimer); clearTimeout(loadTimer);
            if (previousOverflow !== null) document.body.style.overflow = previousOverflow;
        },
    };
};
