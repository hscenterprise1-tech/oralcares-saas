/**
 * Class fragments shared by every foundation component, so focus, disabled and
 * control styling are defined once. All colours come from the `co-*` tokens.
 */
export const focusRing =
  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-co-focus focus-visible:ring-offset-2 focus-visible:ring-offset-co-surface';

export const disabledState = 'disabled:cursor-not-allowed disabled:opacity-50';

/** The look shared by text inputs, selects and textareas. */
export const controlBase =
  'block w-full rounded-co-md border border-co-line-strong bg-co-surface px-3 text-co-base text-co-ink placeholder:text-co-text-muted/70 ' +
  'transition-colors duration-co-fast hover:border-co-slate-400 ' +
  'focus:border-co-focus focus:outline-none focus:ring-2 focus:ring-co-focus/30 ' +
  'disabled:cursor-not-allowed disabled:bg-co-surface-subtle disabled:text-co-text-disabled ' +
  'read-only:bg-co-surface-subtle read-only:text-co-text-secondary';

export const controlInvalid = 'border-co-danger-solid hover:border-co-danger-solid focus:border-co-danger-solid focus:ring-co-danger-solid/25';
