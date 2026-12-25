/**
 * The browser's copy of an unsigned visit, sealed with AES-GCM. The key comes from the server for one user of one clinic
 * and is never stored here, so whoever uses this computer next cannot read the copy, and the same person still gets it
 * back after signing in again.
 */

const PREFIX = 'v1.';
const IV_BYTES = 12;

const toText = (bytes: Uint8Array) => btoa(Array.from(bytes, (byte) => String.fromCharCode(byte)).join(''));
const toBytes = (text: string) => Uint8Array.from(atob(text), (char) => char.charCodeAt(0));

const importKey = (key: string) => crypto.subtle.importKey('raw', toBytes(key), 'AES-GCM', false, ['encrypt', 'decrypt']);

/** Null where it cannot be sealed (no key, or a page that is not on HTTPS): the caller then keeps nothing here. */
export async function sealDraft(key: string | null, text: string): Promise<string | null> {
  if (!key || !globalThis.crypto?.subtle) {
    return null;
  }
  const iv = crypto.getRandomValues(new Uint8Array(IV_BYTES));
  const sealed = new Uint8Array(await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await importKey(key), new TextEncoder().encode(text)));

  return `${PREFIX}${toText(iv)}.${toText(sealed)}`;
}

/** Null for a copy this key does not open. */
export async function openDraft(key: string | null, stored: string): Promise<string | null> {
  if (!key || !globalThis.crypto?.subtle || !stored.startsWith(PREFIX)) {
    return null;
  }
  try {
    const [iv, sealed] = stored.slice(PREFIX.length).split('.');

    return new TextDecoder().decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: toBytes(iv) }, await importKey(key), toBytes(sealed)));
  } catch {
    return null;
  }
}
