import intentSubmission from './transfer-intent-submission';
import listingView from './listing-view';

const displayNumber = new Intl.NumberFormat('hu-HU', { maximumFractionDigits: 3 });
const editNumber = new Intl.NumberFormat('hu-HU', { useGrouping: false, maximumFractionDigits: 3 });

async function getJson(url, signal) {
    let response;
    try {
        response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal,
        });
    } catch (error) {
        if (error.name === 'AbortError') throw error;
        throw new Error('A kapcsolat megszakadt. Próbáld meg újra.');
    }
    const result = await response.json().catch(() => null);
    if (response.ok && Array.isArray(result?.data)) return result;
    if (response.redirected || [401, 419].includes(response.status)) {
        throw new Error('A munkamenet lejárt. Jelentkezz be újra az adatok megtekintéséhez.');
    }
    throw new Error(result?.message || 'Az adatok betöltése sikertelen.');
}

export default ({ urls, canManage, sortColumns, filters }) => ({
    ...intentSubmission(result => Boolean(result?.vehicle?.id)),
    ...listingView('vehicles'),
    vehicles: [],
    search: '',
    status: canManage ? '' : 'active',
    sortBy: filters.sort_by,
    thenBy: filters.then_by || '',
    thenDirection: filters.then_dir || 'asc',
    sortDirection: filters.sort_dir === 'asc' ? 'ascending' : 'descending',
    page: filters.page,
    pageSize: filters.per_page,
    firstItem: 0,
    lastItem: 0,
    total: 0,
    lastPage: 1,
    searchTimer: null,
    loading: true,
    loadError: '',
    listRequest: null,
    notice: '',
    editor: null,
    transition: null,
    pending: null,
    needsRefresh: false,
    relatedVehicle: null,
    relatedStatus: 'all',
    related: null,
    relatedRequest: null,
    relatedError: '',

    init() {
        listingView('vehicles').init.call(this);
        this.$nextTick(() => {
            // Adopt edits the browser accepted while the frontend bundle was loading.
            this.search = this.$refs.searchInput.value;
            this.status = this.statusField()?.value ?? 'active';
            if (this.search !== filters.search || this.status !== filters.status) this.applyFilters('replace');
            else this.loadVehicles();
        });
    },
    destroy() {
        clearTimeout(this.searchTimer);
        this.listRequest?.abort();
        this.listRequest = null;
        this.relatedRequest?.abort();
        this.relatedRequest = null;
    },

    get results() { return this.vehicles; },
    get sortLabel() { return `· ${sortColumns[this.sortBy]} ${this.sortArrow(this.sortBy)}`; },
    setSort(key) {
        this.sortDirection = this.sortBy === key && this.sortDirection === 'ascending' ? 'descending' : 'ascending';
        this.sortBy = key;
        if (this.thenBy === key) this.thenBy = '';
        this.publishSort();
        this.applyFilters();
    },
    sortArrow(key) {
        if (this.thenBy === key) return this.thenDirection === 'desc' ? '₂↓' : '₂↑';
        if (this.sortBy !== key) return '↕';
        return this.sortDirection === 'ascending' ? '↑' : '↓';
    },
    sortParameters() {
        return {
            sort_by: this.sortBy, sort_dir: this.sortDirection === 'ascending' ? 'asc' : 'desc',
            ...(this.thenBy ? { then_by: this.thenBy, then_dir: this.thenDirection } : {}),
        };
    },
    publishSort() {
        this.$dispatch('listing-sort-state', { form: 'vehicle-filters', sort: this.sortParameters() });
    },
    statusField() {
        return this.$root.querySelector('#vehicle-filter-status');
    },
    submitList(event) {
        const data = new FormData(event.currentTarget);
        this.search = data.get('search') ?? '';
        this.status = canManage ? (data.get('status') ?? 'active') : 'active';
        this.sortBy = data.get('sort_by') || 'name';
        this.sortDirection = data.get('sort_dir') === 'desc' ? 'descending' : 'ascending';
        this.thenBy = data.get('then_by') || '';
        this.thenDirection = data.get('then_dir') === 'desc' ? 'desc' : 'asc';
        const field = this.statusField();
        if (field) {
            for (const option of field.options) option.defaultSelected = option.value === this.status;
            field.value = this.status;
        }

        this.$dispatch('listing-filters-applied', 'vehicle-filters');
        this.publishSort();
        this.applyFilters();
    },
    queueSearch() {
        clearTimeout(this.searchTimer);
        this.listRequest?.abort();
        this.searchTimer = setTimeout(() => this.applyFilters(), 240);
    },
    applyFilters(historyMode = 'push') {
        this.page = 1;
        this.navigateList(historyMode);
    },
    goToPage(page) {
        if (page < 1 || page > this.lastPage || page === this.page) return;
        this.page = page;
        this.navigateList('push');
    },
    navigateList(historyMode) {
        clearTimeout(this.searchTimer);
        this.updateListUrl(historyMode);
        this.loadVehicles();
    },
    listParameters() {
        const values = {
            search: this.search.trim(), status: this.status, ...this.sortParameters(),
            per_page: this.pageSize, page: this.page,
        };
        for (const [key, value] of Object.entries({search: '', status: 'active', sort_by: 'name', sort_dir: 'asc', per_page: 15, page: 1})) {
            if (values[key] === value) delete values[key];
        }
        return new URLSearchParams(values);
    },
    updateListUrl(mode) {
        const url = new URL(location.href);
        url.search = this.listParameters().toString();
        if (url.href === location.href) return;
        if (mode === 'replace') history.replaceState(history.state, '', url);
        else history.pushState(history.state, '', url);
    },
    restoreList() {
        clearTimeout(this.searchTimer);
        const query = new URLSearchParams(location.search);
        this.search = (query.get('search') ?? '').slice(0, 200);
        this.status = canManage && ['all', 'active', 'inactive'].includes(query.get('status')) ? query.get('status') : 'active';
        this.sortBy = Object.hasOwn(sortColumns, query.get('sort_by')) ? query.get('sort_by') : 'name';
        this.sortDirection = query.get('sort_dir') === 'desc' ? 'descending' : 'ascending';
        const thenBy = query.get('then_by');
        this.thenBy = Object.hasOwn(sortColumns, thenBy) && thenBy !== this.sortBy ? thenBy : '';
        this.thenDirection = query.get('then_dir') === 'desc' ? 'desc' : 'asc';
        const state = this.statusField();
        if (state) {
            for (const option of state.options) option.defaultSelected = option.value === this.status;
            state.value = this.status;
        }
        this.publishSort();
        this.page = Math.max(1, Math.min(2147483647, Number.parseInt(query.get('page'), 10) || 1));
        const size = Number(query.get('per_page'));
        this.pageSize = [15, 25, 50, 100].includes(size) ? size : 15;
        this.loadVehicles();
    },
    clearVehicleFilters() {
        this.search = '';
        this.status = 'active';
        const field = this.statusField();
        if (field) {
            for (const option of field.options) option.defaultSelected = option.value === this.status;
            field.value = this.status;
        }
        this.applyFilters();
        this.$refs.searchInput.focus();
    },
    get commandLocked() { return this.submitting || this.pending !== null || this.needsRefresh; },
    get editorDeactivates() { return this.editor?.wasActive === true && !this.editor.active; },
    get canSaveEditor() {
        return Boolean(this.editor && !this.commandLocked && (!this.editorDeactivates || this.editor.inactivationConfirmed));
    },

    massLabel(grams) { return grams == null ? 'Nincs megadva' : displayNumber.format(grams / 1000) + ' kg'; },
    slotsLabel(slots) { return slots == null ? 'Nincs megadva' : displayNumber.format(slots) + ' hely'; },
    fieldError(key) { return this.fieldErrors[key]?.[0] ?? ''; },
    vehicleUrl(template, id) { return template.replace('__vehicle__', encodeURIComponent(id)); },

    async loadVehicles() {
        this.listRequest?.abort();
        const request = new AbortController();
        this.listRequest = request;
        this.loading = true;
        this.loadError = '';
        try {
            const url = new URL(urls.index);
            url.search = this.listParameters().toString();
            url.searchParams.set('registry', '1');
            const result = await getJson(url, request.signal);
            if (this.listRequest !== request || request.signal.aborted) return;
            this.vehicles = result.data;
            this.firstItem = result.from ?? 0;
            this.lastItem = result.to ?? 0;
            this.total = result.total;
            this.lastPage = result.last_page;
            if (this.page !== result.current_page) {
                this.page = result.current_page;
                this.updateListUrl('replace');
            }
        } catch (error) {
            if (this.listRequest === request && error.name !== 'AbortError') this.loadError = error.message;
        } finally {
            if (this.listRequest === request) {
                this.listRequest = null;
                this.loading = false;
            }
        }
    },

    openEditor(vehicle = null) {
        if (!canManage || this.commandLocked) return;
        this.resetIntentSubmission();
        this.editor = {
            id: vehicle?.id ?? null,
            version: vehicle?.version ?? null,
            name: vehicle?.name ?? '',
            registration: vehicle?.registration_number ?? '',
            payload: vehicle?.payload_capacity_grams == null ? '' : editNumber.format(vehicle.payload_capacity_grams / 1000),
            slots: vehicle?.pallet_slots_capacity == null ? '' : String(vehicle.pallet_slots_capacity),
            note: vehicle?.note ?? '',
            active: vehicle?.active ?? true,
            wasActive: vehicle?.active ?? null,
            reason: '',
            inactivationConfirmed: false,
        };
        this.$refs.editorDialog.showModal();
        this.$nextTick(() => this.$refs.nameInput.focus());
    },
    openTransition(vehicle) {
        if (!canManage || this.commandLocked) return;
        this.resetIntentSubmission();
        this.transition = { vehicle, reason: '' };
        this.$refs.transitionDialog.showModal();
        this.$nextTick(() => this.$refs.transitionCancel.focus());
    },
    closeCommand(dialog) {
        if (this.submitting || this.pending) return;
        dialog.close();
        this.editor = null;
        this.transition = null;
        this.needsRefresh = false;
        this.resetIntentSubmission();
    },

    async saveEditor() {
        if (!canManage || !this.canSaveEditor) return;
        const editor = this.editor;
        const payload = {
            name: editor.name.trim(),
            registration_number: editor.registration.trim() || null,
            payload_capacity_kg: editor.payload.trim().replace(',', '.') || null,
            pallet_slots_capacity: editor.slots.trim() || null,
            note: editor.note.trim() || null,
            active: editor.active,
        };
        if (editor.id !== null) payload.version = editor.version;
        if (this.editorDeactivates) payload.inactivation_reason = editor.reason.trim() || null;
        await this.submitCommand({
            dialog: 'editorDialog',
            url: editor.id === null ? urls.index : this.vehicleUrl(urls.update, editor.id),
            method: editor.id === null ? 'POST' : 'PATCH',
            payload,
            transition: editor.wasActive !== null && editor.wasActive !== editor.active,
        });
    },
    async saveTransition() {
        if (!canManage || this.commandLocked || !this.transition) return;
        const { vehicle, reason } = this.transition;
        const payload = { version: vehicle.version, active: !vehicle.active };
        if (vehicle.active) payload.inactivation_reason = reason.trim() || null;
        await this.submitCommand({
            dialog: 'transitionDialog',
            url: this.vehicleUrl(urls.update, vehicle.id),
            method: 'PATCH',
            payload,
            transition: true,
        });
    },
    async retryCommand() {
        if (canManage && this.pending && !this.submitting) await this.submitCommand(this.pending);
    },
    async submitCommand(command) {
        const result = await this.sendIntent(command.url, command.method, command.payload);
        this.pending = null;
        if (!result) {
            const status = this.submissionStatus;
            this.needsRefresh = [401, 403, 404, 409, 419].includes(status);
            if (status === null || status < 400 || status >= 500) this.pending = command;
            return;
        }
        const action = command.transition
            ? (result.vehicle.active ? 'Jármű újraaktiválva' : 'Jármű inaktiválva')
            : (command.method === 'POST' ? 'Jármű létrehozva' : 'Jármű adatai mentve');
        this.notice = action + ' · ' + result.vehicle.name;
        this.closeCommand(this.$refs[command.dialog]);
        this.$refs.searchInput.focus();
        await this.loadVehicles();
    },
    async refreshAfterConflict(dialog) {
        this.closeCommand(dialog);
        this.$refs.searchInput.focus();
        await this.loadVehicles();
    },

    openRelated(vehicle) {
        this.relatedVehicle = vehicle;
        this.relatedStatus = 'all';
        this.related = null;
        this.$refs.relatedDialog.showModal();
        this.$nextTick(() => this.$refs.relatedFilter.focus());
        this.loadRelated();
    },
    closeRelated() {
        this.relatedRequest?.abort();
        this.relatedRequest = null;
        this.$refs.relatedDialog.close();
        this.relatedVehicle = null;
    },
    async loadRelated(page = 1) {
        this.relatedRequest?.abort();
        const request = new AbortController();
        this.relatedRequest = request;
        this.relatedError = '';
        const target = this.vehicleUrl(urls.shipments, this.relatedVehicle.id);
        const url = new URL(target, window.location.href);
        url.searchParams.set('status', this.relatedStatus);
        url.searchParams.set('page', page);
        try {
            const result = await getJson(url, request.signal);
            if (this.relatedRequest === request) this.related = result;
        } catch (error) {
            if (this.relatedRequest === request) this.relatedError = error.message;
        } finally {
            if (this.relatedRequest === request) this.relatedRequest = null;
        }
    },
});
