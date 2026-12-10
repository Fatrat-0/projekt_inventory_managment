// Revalidate cached/background pages without discarding a draft when access is unchanged.
const meta = document.querySelector('meta[name="read-access"]');
if (meta) {
    let request = 0;
    let controller;
    const hide = () => document.documentElement.classList.add('read-access-checking');
    const show = () => {
        document.documentElement.classList.remove('read-access-checking');
        document.getElementById('read-access-retry')?.remove();
    };
    async function verify() {
        const id = ++request;
        controller?.abort();
        const currentController = new AbortController();
        controller = currentController;
        hide();
        const timeout = setTimeout(() => currentController.abort(), 8000);
        try {
            const response = await fetch(meta.dataset.endpoint, {headers:{Accept:'application/json'}, cache:'no-store', signal:currentController.signal});
            const data = await response.json();
            if (id !== request) return;
            if (!response.ok || data.fingerprint !== meta.content) { window.location.reload(); return; }
            show();
        } catch {
            if (id !== request || document.visibilityState === 'hidden') return;
            let panel = document.getElementById('read-access-retry');
            if (!panel) {
                panel = document.createElement('div');
                panel.id = 'read-access-retry';
                panel.className = 'read-access-retry';
                panel.setAttribute('role','alert');
                const text = document.createElement('p');
                text.textContent = 'A hozzáférés nem ellenőrizhető. A korábbi adatokat az új ellenőrzésig elrejtettük.';
                const retry = document.createElement('button');
                retry.type = 'button'; retry.textContent = 'Ellenőrzés újra';
                retry.addEventListener('click',verify);
                panel.append(text,retry);document.body.append(panel);
            }
        } finally { clearTimeout(timeout); }
    }
    window.addEventListener('pagehide',event=>{ ++request;controller?.abort();if(event.persisted)hide(); });
    window.addEventListener('pageshow',event=>{if(event.persisted)verify();});
    document.addEventListener('visibilitychange',()=>{
        if(document.visibilityState==='hidden'){++request;controller?.abort();hide();}
        else verify();
    });
}
