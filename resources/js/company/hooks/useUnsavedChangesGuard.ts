import React from 'react';
import { router } from '@inertiajs/react';

/**
 * Warns before a form with unsaved changes is left.
 *
 * Covers both ways of leaving: an in-app visit (Inertia's `before` event) and
 * closing or reloading the tab (`beforeunload`). Pass `dirty` from the form
 * (`form.isDirty` with Inertia's `useForm`). The message is the browser's own
 * for tab close and `message` for in-app visits.
 */
export function useUnsavedChangesGuard(dirty: boolean, message = 'You have changes that are not saved. Leave without saving?') {
  React.useEffect(() => {
    if (!dirty) {
      return;
    }

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };

    window.addEventListener('beforeunload', onBeforeUnload);
    const removeInertia = router.on('before', () => window.confirm(message));

    return () => {
      window.removeEventListener('beforeunload', onBeforeUnload);
      removeInertia();
    };
  }, [dirty, message]);
}
