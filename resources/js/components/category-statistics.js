import listingView from './listing-view';

export default (options = {}) => {
    const base = listingView('category-statistics');
    return {
        ...base,
        expanded: options.expanded ?? [],
        branches: options.branches ?? [],
        toggle(id) { this.expanded = this.expanded.includes(id) ? this.expanded.filter(value => value !== id) : [...this.expanded, id]; },
        visible(ancestors) { return ancestors.every(id => this.expanded.includes(id)); },
        openAll() { this.expanded = [...this.branches]; },
        closeAll() { this.expanded = []; },
        treeKey(event, id, ancestors, branch) {
            if (event.key === 'ArrowRight' && branch) {
                event.preventDefault(); if (!this.expanded.includes(id)) this.toggle(id);
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                if (this.expanded.includes(id)) this.toggle(id);
                else if (ancestors.length) this.$nextTick(() => this.treeButtons().find(node => Number(node.dataset.treeMain) === ancestors.at(-1))?.focus());
            } else if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                const nodes = this.treeButtons(); const index = nodes.indexOf(event.currentTarget);
                event.preventDefault();
                nodes[event.key === 'Home' ? 0 : event.key === 'End' ? nodes.length - 1 : index + (event.key === 'ArrowDown' ? 1 : -1)]?.focus();
            }
        },
        treeButtons() { return [...this.$root.querySelectorAll('[data-tree-main]')].filter(node => node.offsetParent !== null); },
    };
};
