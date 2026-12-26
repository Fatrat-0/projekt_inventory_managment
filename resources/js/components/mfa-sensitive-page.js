// Do not retain enrollment material or one-time recovery codes in a cached page DOM.
window.addEventListener('pagehide', () => {
    document.querySelectorAll('[data-mfa-history-notice]').forEach(node => { node.dataset.cleared = 'true'; });
    window.dispatchEvent(new Event('mfa-clear'));
    document.querySelectorAll('[data-mfa-secret], [data-mfa-code-source], [data-mfa-code], [data-mfa-recovery]').forEach(input => { input.value = ''; input.defaultValue = ''; input.textContent = ''; });
    document.querySelectorAll('[data-recovery-code]').forEach(node => node.textContent = '');
    document.querySelectorAll('[data-mfa-qr]').forEach(node => node.replaceChildren());
});
window.addEventListener('pageshow', event => {
    if (event.persisted) document.querySelectorAll('[data-mfa-history-notice][data-cleared]').forEach(node => { node.hidden = false; });
});
