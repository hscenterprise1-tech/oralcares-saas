import React from 'react';
import { Check, ChevronDown, Search, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { controlBase, controlInvalid, disabledState, focusRing } from './styles';

/* ───────────── FormField: label, help text and error, wired to the control ───────────── */

interface FieldContextValue {
  id: string;
  invalid: boolean;
  describedBy?: string;
  required?: boolean;
}

const FieldContext = React.createContext<FieldContextValue | null>(null);

/** The props a control takes from the field around it. */
function useField(own: { id?: string; invalid?: boolean; 'aria-describedby'?: string }) {
  const field = React.useContext(FieldContext);
  const fallback = React.useId();

  return {
    id: own.id ?? field?.id ?? fallback,
    invalid: own.invalid ?? field?.invalid ?? false,
    describedBy: [own['aria-describedby'], field?.describedBy].filter(Boolean).join(' ') || undefined,
    required: field?.required,
  };
}

/**
 * A label, the control, help text and the validation message, tied together.
 *
 * The label points at the control, the help and error text are announced with
 * it (`aria-describedby`), and an error also sets `aria-invalid`, so nothing
 * depends on colour. Pass the server's validation message as `error`.
 */
export function FormField({
  label,
  help,
  error,
  required,
  optionalLabel,
  className,
  children,
}: {
  label: string;
  help?: string;
  error?: string | null;
  required?: boolean;
  optionalLabel?: boolean;
  className?: string;
  children: React.ReactNode;
}) {
  const id = React.useId();
  const helpId = help ? `${id}-help` : undefined;
  const errorId = error ? `${id}-error` : undefined;

  return (
    <FieldContext.Provider value={{ id, invalid: Boolean(error), describedBy: [helpId, errorId].filter(Boolean).join(' ') || undefined, required }}>
      <div className={cn('space-y-1.5', className)}>
        <label htmlFor={id} className="block text-co-sm font-semibold text-co-ink">
          {label}
          {required && <span className="ml-0.5 text-co-danger-fg" aria-hidden>*</span>}
          {optionalLabel && !required && <span className="ml-1.5 text-co-xs font-normal text-co-text-muted">Optional</span>}
        </label>
        {children}
        {help && !error && (
          <p id={helpId} className="text-co-xs text-co-text-muted">
            {help}
          </p>
        )}
        {error && (
          <p id={errorId} role="alert" className="text-co-xs font-medium text-co-danger-fg">
            {error}
          </p>
        )}
      </div>
    </FieldContext.Provider>
  );
}

/* ───────────── Text controls ───────────── */

export interface InputProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'size'> {
  invalid?: boolean;
}

export const Input = React.forwardRef<HTMLInputElement, InputProps>(function Input({ invalid, className, ...rest }, ref) {
  const field = useField({ id: rest.id, invalid, 'aria-describedby': rest['aria-describedby'] });

  return (
    <input
      ref={ref}
      {...rest}
      id={field.id}
      aria-invalid={field.invalid || undefined}
      aria-describedby={field.describedBy}
      aria-required={field.required || undefined}
      className={cn(controlBase, 'h-10 min-h-co-touch sm:min-h-0', field.invalid && controlInvalid, className)}
    />
  );
});

export interface TextareaProps extends React.TextareaHTMLAttributes<HTMLTextAreaElement> {
  invalid?: boolean;
}

export const Textarea = React.forwardRef<HTMLTextAreaElement, TextareaProps>(function Textarea({ invalid, className, rows = 4, ...rest }, ref) {
  const field = useField({ id: rest.id, invalid, 'aria-describedby': rest['aria-describedby'] });

  return (
    <textarea
      ref={ref}
      rows={rows}
      {...rest}
      id={field.id}
      aria-invalid={field.invalid || undefined}
      aria-describedby={field.describedBy}
      aria-required={field.required || undefined}
      className={cn(controlBase, 'py-2', field.invalid && controlInvalid, className)}
    />
  );
});

/** A native select: reliable on every phone, keyboard and screen reader. */
export interface SelectProps extends React.SelectHTMLAttributes<HTMLSelectElement> {
  invalid?: boolean;
  options?: Array<{ value: string | number; label: string; disabled?: boolean }>;
  placeholder?: string;
}

export const Select = React.forwardRef<HTMLSelectElement, SelectProps>(function Select({ invalid, className, options, placeholder, children, ...rest }, ref) {
  const field = useField({ id: rest.id, invalid, 'aria-describedby': rest['aria-describedby'] });

  return (
    <div className="relative">
      <select
        ref={ref}
        {...rest}
        id={field.id}
        aria-invalid={field.invalid || undefined}
        aria-describedby={field.describedBy}
        aria-required={field.required || undefined}
        className={cn(controlBase, 'h-10 min-h-co-touch appearance-none pr-9 sm:min-h-0', field.invalid && controlInvalid, className)}
      >
        {placeholder !== undefined && <option value="">{placeholder}</option>}
        {options?.map((option) => (
          <option key={option.value} value={option.value} disabled={option.disabled}>
            {option.label}
          </option>
        ))}
        {children}
      </select>
      <ChevronDown className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-co-text-muted" aria-hidden />
    </div>
  );
});

/** A date. The browser's own picker is used, so it is accessible and localised. */
export const DateInput = React.forwardRef<HTMLInputElement, InputProps>(function DateInput(props, ref) {
  return <Input ref={ref} type="date" {...props} />;
});

/**
 * A from and to date. Each end limits the other (`min`, `max`), so an inverted
 * range cannot be typed. Reports both values on every change.
 */
export function DateRangeInput({
  from,
  to,
  onChange,
  legend = 'Date range',
  fromLabel = 'From',
  toLabel = 'To',
  invalid,
  disabled,
}: {
  from: string;
  to: string;
  onChange: (range: { from: string; to: string }) => void;
  legend?: string;
  fromLabel?: string;
  toLabel?: string;
  invalid?: boolean;
  disabled?: boolean;
}) {
  const id = React.useId();

  return (
    <fieldset className="grid grid-cols-1 gap-3 sm:grid-cols-2" disabled={disabled}>
      <legend className="sr-only">{legend}</legend>
      <div>
        <label htmlFor={`${id}-from`} className="mb-1.5 block text-co-sm font-semibold text-co-ink">
          {fromLabel}
        </label>
        <Input id={`${id}-from`} type="date" value={from} max={to || undefined} invalid={invalid} onChange={(event) => onChange({ from: event.target.value, to })} />
      </div>
      <div>
        <label htmlFor={`${id}-to`} className="mb-1.5 block text-co-sm font-semibold text-co-ink">
          {toLabel}
        </label>
        <Input id={`${id}-to`} type="date" value={to} min={from || undefined} invalid={invalid} onChange={(event) => onChange({ from, to: event.target.value })} />
      </div>
    </fieldset>
  );
}

/** A search box with a clear button. Controlled; the caller decides when to query. */
export function SearchInput({
  value,
  onChange,
  placeholder = 'Search',
  label = 'Search',
  className,
}: {
  value: string;
  onChange: (value: string) => void;
  placeholder?: string;
  label?: string;
  className?: string;
}) {
  return (
    <div role="search" className={cn('relative', className)}>
      <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-co-text-muted" aria-hidden />
      <input
        type="search"
        value={value}
        onChange={(event) => onChange(event.target.value)}
        placeholder={placeholder}
        aria-label={label}
        className={cn(controlBase, 'h-10 min-h-co-touch pl-9 pr-9 sm:min-h-0 [&::-webkit-search-cancel-button]:hidden')}
      />
      {value && (
        <button
          type="button"
          onClick={() => onChange('')}
          aria-label="Clear search"
          className={cn('absolute right-2 top-1/2 -translate-y-1/2 rounded-co-sm p-1 text-co-text-muted hover:text-co-ink', focusRing)}
        >
          <X className="h-4 w-4" aria-hidden />
        </button>
      )}
    </div>
  );
}

/* ───────────── Choice controls ───────────── */

interface ChoiceProps extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'type' | 'size'> {
  label: React.ReactNode;
  description?: React.ReactNode;
}

/** A checkbox with its label. The whole label is the click target. */
export const Checkbox = React.forwardRef<HTMLInputElement, ChoiceProps>(function Checkbox({ label, description, className, id, disabled, ...rest }, ref) {
  const generated = React.useId();
  const inputId = id ?? generated;

  return (
    <div className={cn('flex items-start gap-3', className)}>
      <span className="relative mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center">
        <input
          ref={ref}
          id={inputId}
          type="checkbox"
          disabled={disabled}
          className={cn(
            'peer h-5 w-5 cursor-pointer appearance-none rounded-co-sm border border-co-line-strong bg-co-surface transition-colors duration-co-fast',
            'checked:border-co-primary checked:bg-co-primary hover:border-co-slate-400',
            focusRing,
            disabledState
          )}
          {...rest}
        />
        <Check className="pointer-events-none absolute h-3.5 w-3.5 text-co-on-primary opacity-0 peer-checked:opacity-100" aria-hidden />
      </span>
      <label htmlFor={inputId} className={cn('min-w-0 cursor-pointer text-co-base text-co-ink', disabled && 'cursor-not-allowed opacity-60')}>
        <span className="block">{label}</span>
        {description && <span className="mt-0.5 block text-co-sm text-co-text-muted">{description}</span>}
      </label>
    </div>
  );
});

/** A group of radio buttons that arrow-key between options. */
export function RadioGroup<T extends string>({
  legend,
  name,
  value,
  onChange,
  options,
  error,
  orientation = 'vertical',
  disabled,
}: {
  legend: string;
  name: string;
  value: T | '';
  onChange: (value: T) => void;
  options: Array<{ value: T; label: string; description?: string; disabled?: boolean }>;
  error?: string | null;
  orientation?: 'vertical' | 'horizontal';
  disabled?: boolean;
}) {
  const base = React.useId();

  return (
    <fieldset disabled={disabled} aria-invalid={Boolean(error) || undefined} className="space-y-2">
      <legend className="text-co-sm font-semibold text-co-ink">{legend}</legend>
      <div className={cn('flex gap-x-6 gap-y-3', orientation === 'vertical' ? 'flex-col' : 'flex-row flex-wrap')} role="radiogroup">
        {options.map((option) => {
          const id = `${base}-${option.value}`;

          return (
            <div key={option.value} className="flex items-start gap-3">
              <input
                id={id}
                type="radio"
                name={name}
                value={option.value}
                checked={value === option.value}
                disabled={option.disabled}
                onChange={() => onChange(option.value)}
                className={cn(
                  'mt-0.5 h-5 w-5 shrink-0 cursor-pointer appearance-none rounded-full border border-co-line-strong bg-co-surface transition-colors duration-co-fast',
                  'checked:border-[6px] checked:border-co-primary hover:border-co-slate-400',
                  focusRing,
                  disabledState
                )}
              />
              <label htmlFor={id} className="cursor-pointer text-co-base text-co-ink">
                <span className="block">{option.label}</span>
                {option.description && <span className="mt-0.5 block text-co-sm text-co-text-muted">{option.description}</span>}
              </label>
            </div>
          );
        })}
      </div>
      {error && (
        <p role="alert" className="text-co-xs font-medium text-co-danger-fg">
          {error}
        </p>
      )}
    </fieldset>
  );
}

/** An on/off switch for a setting that takes effect immediately or on save. */
export function Switch({
  checked,
  onChange,
  label,
  description,
  disabled,
  id,
}: {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label: string;
  description?: string;
  disabled?: boolean;
  id?: string;
}) {
  const generated = React.useId();
  const switchId = id ?? generated;

  return (
    <div className="flex items-start justify-between gap-4">
      <label htmlFor={switchId} className={cn('min-w-0 cursor-pointer', disabled && 'cursor-not-allowed opacity-60')}>
        <span className="block text-co-base font-medium text-co-ink">{label}</span>
        {description && <span className="mt-0.5 block text-co-sm text-co-text-muted">{description}</span>}
      </label>
      <button
        id={switchId}
        type="button"
        role="switch"
        aria-checked={checked}
        disabled={disabled}
        onClick={() => onChange(!checked)}
        className={cn(
          'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-co-base',
          checked ? 'bg-co-accent' : 'bg-co-slate-300',
          focusRing,
          disabledState
        )}
      >
        <span className={cn('inline-block h-5 w-5 rounded-full bg-white shadow-co-sm transition-transform duration-co-base', checked ? 'translate-x-[22px]' : 'translate-x-0.5')} aria-hidden />
      </button>
    </div>
  );
}
