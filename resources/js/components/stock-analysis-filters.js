export default initial => ({
    productItems: initial.items, loading: false, error: '', sequence: 0, controller: null, timer: null,
    searchProducts(query) {
        clearTimeout(this.timer);
        const sequence = ++this.sequence;
        this.controller?.abort();
        this.productItems = []; this.error = ''; this.loading = true;
        this.timer = setTimeout(async () => {
            this.controller = new AbortController();
            const url = new URL(initial.endpoint, location.origin);
            for (const [key, value] of new FormData(this.$el.tagName==='FORM'?this.$el:this.$el.closest('form'))) if ((initial.filterKeys??['warehouse_id','category_id']).includes(key) && value) url.searchParams.set(key,value);
            url.searchParams.set('lookup',initial.lookup??'products'); url.searchParams.set('search',query);
            try {
                const response = await fetch(url, { signal: this.controller.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('lookup');
                const data = await response.json();
                if (sequence === this.sequence) this.productItems = data.items;
            } catch (error) {
                if (sequence === this.sequence && error.name !== 'AbortError') this.error = initial.errorMessage??'A termékkeresés nem sikerült. Új gépeléssel újrapróbálható.';
            } finally { if (sequence === this.sequence) this.loading = false; }
        }, 200);
    },
    destroy() { clearTimeout(this.timer); this.sequence++; this.controller?.abort(); },
});
