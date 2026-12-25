/*
 * Behavioural check for the dialog focus rule, run by OverlayFocusTest.php with `node`.
 *
 * The project has no browser or component test runner, and the rule is plain logic, so it is exercised here
 * against stand-in elements: what takes focus when a dialog closes after Escape.
 */
import assert from 'node:assert/strict';
import { canTakeFocus, describeOpener, focusTargetAfterClose } from '../../../../resources/js/pages/Company/design/overlayFocus.ts';

function element({ id = '', tag = 'BUTTON', text = '', label = null, connected = true, disabled = false, drawn = true, menu = null } = {}) {
  return {
    closest: (selector) => (selector === '[role="menu"]' && menu ? { getAttribute: (name) => (name === 'aria-labelledby' ? menu : null) } : null),
    id,
    tagName: tag,
    textContent: text,
    isConnected: connected,
    disabled,
    getAttribute: (name) => (name === 'aria-label' ? label : null),
    getClientRects: () => ({ length: drawn ? 1 : 0 }),
    focus() {},
  };
}

const page = (controls = [], byId = {}) => ({
  getElementById: (id) => byId[id] ?? null,
  querySelectorAll: () => controls,
});

const main = element({ id: 'company-main', tag: 'MAIN' });

// 1. The opener is still on the page: focus goes back to it.
{
  const opener = element({ text: 'Import' });
  assert.equal(focusTargetAfterClose(opener, describeOpener(opener), page([opener]), main), opener);
}

// 2. The opener was removed (it lived in a menu that closed): an equivalent control takes focus.
{
  const gone = element({ text: 'Add note', connected: false });
  const twin = element({ text: 'Add note' });
  const other = element({ text: 'Delete' });
  assert.equal(focusTargetAfterClose(gone, describeOpener(gone), page([other, twin]), main), twin);
}

// 3. Same id wins over a name match.
{
  const gone = element({ id: 'new-deal', text: 'New deal', connected: false });
  const sameId = element({ id: 'new-deal', text: 'New deal (1)' });
  assert.equal(focusTargetAfterClose(gone, describeOpener(gone), page([], { 'new-deal': sameId }), main), sameId);
}

// 3b. The opener was an item in a menu that closed on click: focus goes to the button that opened the menu.
{
  const item = element({ tag: 'DIV', text: 'Reassign owner', connected: false, menu: 'radix-trigger-1' });
  const trigger = element({ id: 'radix-trigger-1', label: 'More actions' });
  const decoy = element({ tag: 'DIV', text: 'Reassign owner' });
  assert.equal(focusTargetAfterClose(item, describeOpener(item), page([decoy], { 'radix-trigger-1': trigger }), main), trigger);
  // and if that trigger is gone as well, the page's content
  assert.equal(focusTargetAfterClose(item, describeOpener(item), page([]), main), main);
}

// 4. Nothing equivalent is left: focus lands in the page's content, not at the top of the document.
{
  const gone = element({ text: 'Reassign', connected: false });
  assert.equal(focusTargetAfterClose(gone, describeOpener(gone), page([element({ text: 'Other' })]), main), main);
}

// 5. A disabled or undrawn opener cannot take focus, so the rule moves on.
{
  const disabled = element({ text: 'Save', disabled: true });
  assert.equal(canTakeFocus(disabled), false);
  assert.equal(canTakeFocus(element({ text: 'Save', drawn: false })), false);
  assert.equal(focusTargetAfterClose(disabled, describeOpener(disabled), page([disabled]), main), main);
}

// 6. A control named by aria-label is matched by that name, not by its icon-only text.
{
  const gone = element({ text: '', label: 'More actions', connected: false });
  const twin = element({ text: '', label: 'More actions' });
  assert.equal(focusTargetAfterClose(gone, describeOpener(gone), page([twin]), main), twin);
}

// 7. No opener at all (the dialog opened from code): the page's content, or nothing if even that is gone.
{
  assert.equal(focusTargetAfterClose(null, null, page(), main), main);
  assert.equal(focusTargetAfterClose(null, null, page(), null), null);
}

console.log('overlay focus: 8 groups ok');
