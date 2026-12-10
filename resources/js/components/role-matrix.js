export default groups => ({
    query: '', group: '', expanded: Object.fromEntries(groups.map(g => [g.key, g.key === 'administration'])), overrides: {},
    init() {
        this.$watch('query', () => {this.overrides = {};});
        this.$watch('group', () => {this.overrides = {};});
    },
    normalize(value) {return value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('hu');},
    matches(text) {return this.normalize(this.query).trim().split(/\s+/).every(word => this.normalize(text).includes(word));},
    visible(key) {return (!this.group || this.group === key) && groups.find(g => g.key === key).rows.some(row => this.matches(row.text));},
    get found() {return groups.filter(g => !this.group || g.key === this.group).reduce((sum,g) => sum + g.rows.filter(row => this.matches(row.text)).length, 0);},
    isOpen(key) {return Object.hasOwn(this.overrides,key) ? this.overrides[key] : (this.query.trim() || this.group ? true : this.expanded[key]);},
    toggle(key) {if (this.query.trim() || this.group) this.overrides[key] = !this.isOpen(key); else this.expanded[key] = !this.expanded[key];},
    all(value) {for (const g of groups) {this.expanded[g.key] = value; if (this.query.trim() || this.group) this.overrides[g.key] = value;}},
});
