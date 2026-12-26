// Progressive enhancement: move the existing authorized links, never construct another permission catalog.
export default () => ({
    open: false, compact: false, activeInMore: false, activeLabel: '', split: -1,
    items: [], observer: null, mutations: null, frame: null, disposed: false, fontHandler: null, measureCache: null,
    get moreText() { return this.compact ? (this.activeLabel || 'Nézetek') : (this.activeInMore ? `Továbbiak · ${this.activeLabel}` : 'Továbbiak'); },
    get moreLabel() { return `${this.compact ? 'Modulnézetek' : 'Továbbiak'}${this.activeInMore ? ' – Aktív: '+this.activeLabel : ''}`; },
    init() {
        if (typeof HTMLElement.prototype.showPopover !== 'function' || typeof ResizeObserver === 'undefined') return;
        this.items = [...this.$refs.source.querySelectorAll('a[href]')];
        this.measureCache = new Map();
        this.observer = new ResizeObserver(() => this.schedule());
        this.observer.observe(this.$root);
        this.mutations = new MutationObserver(() => this.schedule());
        for (const item of this.items) this.mutations.observe(item, {subtree:true, childList:true, characterData:true, attributes:true, attributeFilter:['style','hidden','aria-current']});
        this.fontHandler = () => this.schedule();
        document.fonts?.addEventListener('loadingdone', this.fontHandler);
        document.fonts?.ready.then(() => { if (!this.disposed) this.schedule(); });
        this.$nextTick(() => this.layout());
    },
    schedule() {
        if (this.disposed || this.frame !== null) return;
        this.frame = requestAnimationFrame(() => { this.frame = null; this.layout(); });
    },
    measure(element) {
        const signature=element.className+'|'+element.innerHTML;
        const cached=this.measureCache.get(element);
        if (cached?.signature===signature) return cached.span;
        const span=cached?.span || document.createElement('span');
        span.replaceChildren();
        span.className = element.className;
        for (const child of element.childNodes) span.append(child.cloneNode(true));
        for (const node of span.querySelectorAll('*')) for (const attribute of [...node.attributes]) {
            if (/^(x-|data-|@|:)/.test(attribute.name) || attribute.name === 'id') node.removeAttribute(attribute.name);
        }
        span.removeAttribute('hidden');
        if (!cached) { this.$refs.measure.append(span);this.observer.observe(span); }
        this.measureCache.set(element,{signature,span});
        return span;
    },
    layout() {
        try { this.layoutItems(); } catch { this.fallbackMode(); }
    },
    fallbackMode() {
        this.disposed=true;this.observer?.disconnect();this.mutations?.disconnect();
        this.close(false);
        for(const item of this.items)this.$refs.source.append(item);
        this.$refs.trigger.hidden=true;this.$root.removeAttribute('data-ready');
        this.$refs.measure.replaceChildren();
    },
    layoutItems() {
        const width = this.$root.getBoundingClientRect().width;
        if (width <= 0 || this.disposed) return;
        const visible = this.items.filter(item => !item.hidden && item.style.display !== 'none');
        this.activeLabel = visible.find(item => item.getAttribute('aria-current') === 'page')?.getAttribute('aria-label') || '';
        const active = visible.findIndex(item => item.getAttribute('aria-current') === 'page');
        const focus = document.activeElement;
        const widths = visible.map(item => this.measure(item).getBoundingClientRect().width);
        const button = this.measure(this.$refs.trigger);
        const buttonText = button.querySelector('span');
        buttonText.textContent = 'Továbbiak';
        const plain = button.getBoundingClientRect().width;
        buttonText.textContent = this.activeLabel ? `Továbbiak · ${this.activeLabel}` : 'Továbbiak';
        const selected = button.getBoundingClientRect().width;
        const gap = parseFloat(getComputedStyle(this.$refs.primary).columnGap) || 4;
        const total = widths.reduce((sum,value) => sum + value, 0) + Math.max(0,visible.length-1)*gap;
        let split = visible.length;
        if (total > width + 0.25) {
            split = 0;
            for (let count=visible.length-1; count>0; count--) {
                const required = widths.slice(0,count).reduce((sum,value)=>sum+value,0) + count*gap + (active>=count ? selected : plain);
                if (required <= width + 0.25) { split=count; break; }
            }
        }
        this.compact = split === 0;
        this.activeInMore = active >= split && active !== -1;
        const overflow = split < visible.length;
        this.$refs.trigger.hidden = !overflow;
        // Avoid needless DOM moves, including blur, while widths change inside the same partition.
        const primary = visible.slice(0,split), more = visible.slice(split);
        const place = (parent, links) => links.forEach((item,index) => { if (parent.children[index] !== item) parent.insertBefore(item,parent.children[index] || null); });
        place(this.$refs.primary, primary);
        place(this.$refs.menu, more);
        for (const item of this.items.filter(item=>!visible.includes(item))) this.$refs.source.append(item);
        this.$refs.fallback.open = false;
        this.$root.dataset.ready = '';
        this.$root.dataset.visibleCount = String(split);
        this.$root.dataset.overflowCount = String(more.length);
        this.split = split;
        if (!overflow) this.close(false);
        if (more.includes(focus)) {
            if (!this.$refs.menu.matches(':popover-open')) this.$refs.menu.showPopover();
            this.position();focus.focus({preventScroll:true});
        } else if (primary.includes(focus)) focus.focus({preventScroll:true});
        else if (!overflow && focus === this.$refs.trigger) (primary.find(item=>item.getAttribute('aria-current')==='page') || primary[0])?.focus({preventScroll:true});
        if (this.open) this.position();
    },
    preparing(event) { if (event.target === this.$refs.menu) this.$refs.menu.removeAttribute('data-positioned'); },
    toggle() {
        if (this.$refs.menu.matches(':popover-open')) { this.close(true); return; }
        this.$refs.menu.showPopover();this.open=true;this.position();
        this.$refs.menu.querySelector('a')?.focus({preventScroll:true});
    },
    changed(event) {
        if (event.target !== this.$refs.menu) return;
        this.open = event.newState === 'open';
        if (this.open) {
            this.position();
            if (!this.$refs.menu.contains(document.activeElement)) this.$refs.menu.querySelector('a')?.focus({preventScroll:true});
        }
    },
    position() {
        const menu=this.$refs.menu;
        if (typeof menu?.showPopover !== 'function' || !menu.matches(':popover-open')) return;
        const anchor=this.$refs.trigger.getBoundingClientRect();
        if (this.$refs.trigger.hidden || anchor.bottom<=0 || anchor.top>=innerHeight) { this.close(false);return; }
        menu.style.maxHeight = Math.max(44,innerHeight-16)+'px';
        const box=menu.getBoundingClientRect();
        const below=innerHeight-anchor.bottom-8, above=anchor.top-8;
        const useAbove=box.height>below && above>below;
        const viewport=Math.max(above,below)<Math.min(box.height,88);
        menu.style.maxHeight=Math.max(44,viewport?innerHeight-16:(useAbove?above:below))+'px';
        const height=menu.getBoundingClientRect().height;
        const left=Math.max(8,Math.min(anchor.left,innerWidth-box.width-8));
        const top=viewport?8:Math.max(8,useAbove?anchor.top-height-4:anchor.bottom+4);
        Object.assign(menu.style,{left:left+'px',top:top+'px'});
        menu.dataset.positioned='';
    },
    close(restore=false) {
        if (typeof this.$refs.menu?.hidePopover==='function' && this.$refs.menu.matches(':popover-open')) this.$refs.menu.hidePopover();
        this.open=false;
        if (restore && !this.$refs.trigger.hidden) this.$refs.trigger.focus({preventScroll:true});
    },
    leave(event) {
        // focusout precedes focusin; activeElement can temporarily be body during native Tab navigation.
        // WebKit can also report null while pressing a menu link. Hiding the
        // popover here removes the link before its click can be dispatched.
        // Native light-dismiss and Escape still handle an actual outside click.
        if (!event.relatedTarget) return;
        if (!this.$refs.menu.contains(event.relatedTarget) && event.relatedTarget !== this.$refs.trigger) this.close(false);
    },
    restore(event) { if(event.persisted){this.close(false);this.schedule();} },
    destroy() {
        this.disposed=true;this.close(false);this.observer?.disconnect();this.mutations?.disconnect();
        if(this.frame!==null)cancelAnimationFrame(this.frame);
        document.fonts?.removeEventListener('loadingdone',this.fontHandler);
    },
});
