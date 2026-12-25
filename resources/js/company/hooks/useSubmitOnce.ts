import React from 'react';

/**
 * Makes an action impossible to run twice at once.
 *
 * `run(fn)` ignores the call while a previous one is still pending, and
 * `pending` drives the disabled and loading state of the control. This is how
 * the foundation stops a double click or an impatient second press from
 * sending a payment, an approval or a delete twice. The server still decides
 * (idempotency keys, row locks); this keeps the screen from asking.
 */
export function useSubmitOnce() {
  const [pending, setPending] = React.useState(false);
  const busy = React.useRef(false);

  const run = React.useCallback(async <T,>(action: () => Promise<T> | T): Promise<T | undefined> => {
    if (busy.current) {
      return undefined;
    }

    busy.current = true;
    setPending(true);

    try {
      return await action();
    } finally {
      busy.current = false;
      setPending(false);
    }
  }, []);

  return { run, pending };
}
