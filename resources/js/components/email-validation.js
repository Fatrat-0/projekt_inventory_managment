// Keep native validity and server validation authoritative. Only the feedback is
// shared: no regex, account lookup, input value storage or custom validity state.
export function emailMessage(input) {
    if (input.validity.valueMissing) return 'Add meg az e-mail-címet.';
    if (input.validity.typeMismatch) return 'Adj meg érvényes e-mail-címet, például: nev@pelda.hu.';
    if (input.validity.tooLong) return 'Az e-mail-cím túl hosszú.';
    return '';
}

const touched = new WeakMap();
let nextId = 0;
function show(input) {
    let feedback = touched.get(input);
    if (!feedback) {
        feedback = document.createElement('p');
        feedback.id = `email-format-error-${++nextId}`;
        feedback.className = 'mt-1 text-sm text-red-700';
        feedback.setAttribute('aria-live', 'polite');
        input.insertAdjacentElement('afterend', feedback);
        input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), feedback.id].filter(Boolean).join(' '));
        touched.set(input, feedback);
    }
    const message = emailMessage(input);
    feedback.textContent = message;
    feedback.hidden = !message;
    input.toggleAttribute('data-email-invalid', Boolean(message));
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
}
const emailInput = input => input instanceof HTMLInputElement && input.type === 'email' && !input.disabled && !input.readOnly;
document.addEventListener('invalid', event => {
    if (!emailInput(event.target)) return;
    event.preventDefault();
    show(event.target);
    // Native invalid events do not bubble. Focus the first invalid field once
    // the browser has finished checking all fields, including other field types.
    queueMicrotask(() => event.target.form?.querySelector(':invalid')?.focus());
}, true);
document.addEventListener('input', event => { if (emailInput(event.target) && touched.has(event.target)) show(event.target); });
window.addEventListener('pageshow', event => {
    if (event.persisted) for (const input of document.querySelectorAll('input[type=email]')) if (touched.has(input)) show(input);
});
