export default endpoint => ({
    expanded: false, loading: false, html: '', error: '', controller: null, request: 0,
    toggle() {
        this.expanded = !this.expanded;
        if (this.expanded) this.load(endpoint);
        else {this.controller?.abort(); ++this.request; this.loading = false; this.html = ''; this.error = '';}
    },
    async load(address) {
        const url = new URL(address, location.origin);
        if (url.origin !== location.origin || url.pathname !== new URL(endpoint,location.origin).pathname) return;
        this.controller?.abort();
        const current = ++this.request;
        this.controller = new AbortController(); this.loading = true; this.error = ''; this.html = '';
        try {
            const response = await fetch(url, {signal:this.controller.signal, credentials:'same-origin', cache:'no-store',headers:{Accept:'text/html'}});
            if (!response.ok || response.redirected) throw new Error('unavailable');
            const html = await response.text();
            if (current === this.request && this.expanded) this.html = html;
        } catch (error) {
            if (error.name !== 'AbortError' && current === this.request && this.expanded) this.error = 'A munkatársak most nem tölthetők be. Frissítsd az oldalt, és ellenőrizd a hozzáférésedet.';
        } finally {if (current === this.request) this.loading = false;}
    },
    paginate(event) {
        const link = event.target.closest('[data-access-members-page]');
        if (link) {event.preventDefault(); this.load(link.href);}
    },
    destroy() {++this.request; this.controller?.abort();},
});
