import React from 'react';

/** Runs `onEscape` when Escape is pressed while `active`. */
export function useEscape(active: boolean, onEscape: () => void) {
  React.useEffect(() => {
    if (!active) {
      return;
    }

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        onEscape();
      }
    };

    document.addEventListener('keydown', onKey);

    return () => document.removeEventListener('keydown', onKey);
  }, [active, onEscape]);
}

/** Runs `onOutside` for a pointer press outside every given element, while `active`. */
export function useOutsideClick(active: boolean, refs: Array<React.RefObject<HTMLElement | null>>, onOutside: () => void) {
  React.useEffect(() => {
    if (!active) {
      return;
    }

    const onDown = (event: MouseEvent | TouchEvent) => {
      const target = event.target as Node;

      if (refs.every((ref) => !ref.current?.contains(target))) {
        onOutside();
      }
    };

    document.addEventListener('mousedown', onDown);
    document.addEventListener('touchstart', onDown);

    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('touchstart', onDown);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [active, onOutside]);
}
