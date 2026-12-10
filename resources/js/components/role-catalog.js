export default initial => ({
    scope: initial.scope, globalRole: initial.scope === 'global' ? initial.selected : 'admin',
    localRole: initial.scope === 'local' ? initial.selected : 'requester', compare: initial.compare,
    listener: null,
    init() {this.collapseDetails();this.listener=()=>this.restore();window.addEventListener('popstate',this.listener);},
    collapseDetails() {
        this.$root.querySelectorAll('[data-role-function-group][open]').forEach(detail => {detail.open=false;});
    },
    setScope(value, focus=false) {
        if (!['global','local'].includes(value)) return;
        this.collapseDetails();this.scope=value;this.sync();
        if (focus) this.$nextTick(()=>this.$refs[value+'Tab'].focus({preventScroll:true}));
    },
    select(value) {
        const choices=this.scope==='global'?['admin','manager','worker']:['requester','dispatch_operator','receiving_operator','supervisor'];
        if (!choices.includes(value)) return;
        this.collapseDetails();
        if(this.scope==='global')this.globalRole=value;else this.localRole=value;
        this.sync();
    },
    toggleCompare() {this.compare=!this.compare;this.sync();},
    sync() {
        const url=new URL(location.href);url.searchParams.set('scope',this.scope);
        url.searchParams.set('selected',this.scope==='global'?this.globalRole:this.localRole);
        if(this.compare)url.searchParams.set('compare','1');else url.searchParams.delete('compare');
        history.replaceState(history.state,'',url);
    },
    restore() {
        this.collapseDetails();
        const params=new URL(location.href).searchParams;
        this.scope=params.get('scope')==='local'?'local':'global';
        const selected=params.get('selected');
        if(this.scope==='global')this.globalRole=['admin','manager','worker'].includes(selected)?selected:'admin';
        else this.localRole=['requester','dispatch_operator','receiving_operator','supervisor'].includes(selected)?selected:'requester';
        this.compare=params.get('compare')==='1';
    },
    destroy() {window.removeEventListener('popstate',this.listener);},
});
