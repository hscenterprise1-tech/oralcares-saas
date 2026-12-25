/**
 * Where keyboard focus goes when a dialog closes.
 *
 * Framework-free on purpose: the decision is a few lines of DOM logic, and keeping it out of the
 * component lets it be exercised on its own (see `tests/Feature/Company/Foundation/OverlayFocusTest.php`).
 *
 * The rule, in order:
 *   1. The element that opened the dialog, if it is still on the page and can take focus.
 *   2. Otherwise — the opener lived in a menu that closed, or the list behind it re-rendered — the control
 *      that opened that menu (a row's "More actions" button), then an element that looks like the same
 *      control (same id, else same accessible name and tag).
 *   3. Otherwise the page's main region, so the reader resumes inside the content and not at the top of
 *      the document, which is where focus falls when its element is removed.
 */

export interface FocusableLike {
  isConnected: boolean;
  focus: (options?: { preventScroll?: boolean }) => void;
  id?: string;
  tagName?: string;
  textContent?: string | null;
  disabled?: boolean;
  hidden?: boolean | string;
  getAttribute?: (name: string) => string | null;
  getClientRects?: () => { length: number };
  closest?: (selector: string) => { getAttribute: (name: string) => string | null } | null;
}

export interface OpenerDescription {
  id: string;
  tag: string;
  name: string;
  /** The id of the control that opened the menu this element sat in, when it sat in one. */
  menuTrigger: string;
}

export interface FocusRoot<T extends FocusableLike> {
  getElementById: (id: string) => T | null;
  querySelectorAll: (selector: string) => ArrayLike<T>;
}

/** The elements a keyboard reader tabs to. */
const CONTROL_SELECTOR = 'button, a[href], [role="button"], [role="menuitem"], summary, input, select, textarea';

const nameOf = (element: FocusableLike): string =>
  (element.getAttribute?.('aria-label') ?? element.textContent ?? '').replace(/\s+/g, ' ').trim();

/** On the page, not disabled, and drawn: the three things focus() needs to take effect. */
export function canTakeFocus(element: FocusableLike | null | undefined): element is FocusableLike {
  if (!element || !element.isConnected || element.disabled || element.hidden === true) {
    return false;
  }

  return element.getClientRects ? element.getClientRects().length > 0 : true;
}

/** A description of the opener that survives the opener being replaced by an equivalent element. */
export function describeOpener(element: FocusableLike | null | undefined): OpenerDescription | null {
  if (!element) {
    return null;
  }

  return {
    id: element.id ?? '',
    tag: (element.tagName ?? '').toLowerCase(),
    name: nameOf(element),
    menuTrigger: element.closest?.('[role="menu"]')?.getAttribute('aria-labelledby') ?? '',
  };
}

export function focusTargetAfterClose<T extends FocusableLike>(
  opener: T | null,
  description: OpenerDescription | null,
  root: FocusRoot<T>,
  main: T | null
): T | null {
  if (canTakeFocus(opener)) {
    return opener;
  }

  if (description) {
    if (description.id) {
      const sameId = root.getElementById(description.id);

      if (canTakeFocus(sameId)) {
        return sameId;
      }
    }

    if (description.menuTrigger) {
      const trigger = root.getElementById(description.menuTrigger);

      if (canTakeFocus(trigger)) {
        return trigger;
      }
    }

    if (description.name) {
      const twin = Array.from(root.querySelectorAll(CONTROL_SELECTOR)).find(
        (candidate) => (candidate.tagName ?? '').toLowerCase() === description.tag && nameOf(candidate) === description.name && canTakeFocus(candidate)
      );

      if (twin) {
        return twin;
      }
    }
  }

  return canTakeFocus(main) ? main : null;
}
