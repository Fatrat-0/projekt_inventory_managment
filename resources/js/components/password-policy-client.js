import data from '../../security/password-client-data.json';

const words = new Set(data.words);
export const policyVersion = data.server_sha256;
export function foldPassword(value) {
    return Array.from(value, char => data.folds[char] ?? char.toLowerCase()).join('').normalize('NFC');
}
// Match complete values only, just like PasswordBlocklist. This is public policy data.
export function rejectsPassword(value) {
    const folded = foldPassword(value);
    if (words.has(folded) || /^(.{1,3})\1+(?![\s\S])/us.test(folded)) return true;
    for (const cycle of ['0123456789', '9876543210', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm']) {
        for (let offset = 0; offset < cycle.length; offset++) {
            if (folded === cycle.repeat(Math.ceil((folded.length + cycle.length) / cycle.length)).slice(offset, offset + folded.length)) return true;
        }
    }
    return /^(?:készletkezelő|keszletkezelo|inventory(?:-?app)?|password|jelsz[oó]|admin(?:istrator)?|rendszergazda|changeme|default|welcome|letmein|qwerty)(?:[ _-]?\p{Nd}{0,10})[!?.]{0,2}(?![\s\S])/u.test(folded);
}
