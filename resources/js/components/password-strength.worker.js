import { estimatePassword } from './password-strength.js';
self.onmessage = ({ data: { id, value } }) => {
    // Bound expensive matching, off the UI thread. Never return the candidate or matches.
    const started = performance.now();
    self.postMessage({ id, ...estimatePassword(value), duration: performance.now() - started });
};
