import React from 'react';

const FOCUSABLE =
  'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Keeps keyboard focus inside an open dialog or drawer and puts it back where
 * it was when the layer closes.
 *
 * On open, focus moves to the first element marked `data-autofocus`, otherwise
 * the first focusable element, otherwise the container itself. Tab and
 * Shift+Tab wrap. The element that had focus before opening gets it back on
 * close, so a keyboard user is never dropped at the top of the page.
 */
export function useFocusTrap(active: boolean, containerRef: React.RefObject<HTMLElement | null>) {
  React.useEffect(() => {
    const container = containerRef.current;

    if (!active || !container) {
      return;
    }

    const previous = document.activeElement as HTMLElement | null;
    const focusables = () => Array.from(container.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((el) => el.offsetParent !== null || el === document.activeElement);

    const first = container.querySelector<HTMLElement>('[data-autofocus]') ?? focusables()[0] ?? container;
    first.focus({ preventScroll: true });

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Tab') {
        return;
      }

      const items = focusables();

      if (items.length === 0) {
        event.preventDefault();
        container.focus();

        return;
      }

      const head = items[0];
      const tail = items[items.length - 1];

      if (event.shiftKey && document.activeElement === head) {
        event.preventDefault();
        tail.focus();
      } else if (!event.shiftKey && document.activeElement === tail) {
        event.preventDefault();
        head.focus();
      }
    };

    container.addEventListener('keydown', onKeyDown);

    return () => {
      container.removeEventListener('keydown', onKeyDown);
      previous?.focus?.({ preventScroll: true });
    };
  }, [active, containerRef]);
}
