import activityChart from './activity-chart';

// Share the established hover/focus/Escape lifecycle; this chart also supports SVG targets and series toggles.
export default (points = []) => Object.defineProperties(activityChart(points), Object.getOwnPropertyDescriptors({
    enabled: ['external_in', 'external_out'],
    focusDay(index) {
        const targets = this.$refs.targets.querySelectorAll('[data-chart-target]');
        targets[Math.max(0, Math.min(index, targets.length - 1))]?.focus();
    },
    get peak() {
        return Math.max(1, ...this.days.flatMap(day => this.enabled.map(key => day.flows?.[key] ?? 0)));
    },
    get axisStep() { return Math.max(1, Math.ceil(this.peak / 4)); },
    barHeight(day, key) { return this.enabled.includes(key) ? day.flows[key] / (this.axisStep * 4) * 200 : 0; },
    toggle(key) { this.enabled = this.enabled.includes(key) ? this.enabled.filter(value => value !== key) : [...this.enabled, key]; },
    position() {
        if (this.activeIndex === null) return;
        const target = this.$refs.targets.querySelectorAll('[data-chart-target]')[this.activeIndex];
        if (!target) return;
        const anchor = target.getBoundingClientRect();
        const root = (this.$refs.tooltip.offsetParent ?? this.$root).getBoundingClientRect();
        if (anchor.bottom < 0 || anchor.top > innerHeight || anchor.right < 0 || anchor.left > innerWidth) { this.dismissed = true; return; }
        const tooltip = this.$refs.tooltip.getBoundingClientRect();
        this.left = Math.max(8 - root.left, Math.min(anchor.left - root.left - tooltip.width / 2, innerWidth - tooltip.width - 8 - root.left));
        this.top = Math.max(8 - root.top, Math.min(anchor.top - root.top - tooltip.height - 8, innerHeight - tooltip.height - 8 - root.top));
    },
}));
