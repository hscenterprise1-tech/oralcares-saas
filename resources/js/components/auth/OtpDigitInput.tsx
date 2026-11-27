import React, { useRef } from 'react';
import { Delete } from 'lucide-react';

export function OtpDigitInput({
  value = '',
  onChange,
  length = 6,
  disabled = false,
}: {
  value: string;
  onChange: (val: string) => void;
  length?: number;
  disabled?: boolean;
}) {
  const inputsRef = useRef<(HTMLInputElement | null)[]>([]);

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>, index: number) => {
    const val = e.target.value;
    if (/^[0-9]$/.test(val)) {
      const arr = value.split('');
      arr[index] = val;
      const newOtp = arr.join('').slice(0, length);
      onChange(newOtp);
      if (index < length - 1) {
        inputsRef.current[index + 1]?.focus();
      }
    } else if (val === '') {
      const arr = value.split('');
      arr[index] = '';
      onChange(arr.join(''));
    }
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>, index: number) => {
    if (e.key === 'Backspace' && !value[index] && index > 0) {
      inputsRef.current[index - 1]?.focus();
    }
  };

  const handlePaste = (e: React.ClipboardEvent<HTMLInputElement>) => {
    e.preventDefault();
    const pasteData = e.clipboardData.getData('text').trim();
    if (/^\d+$/.test(pasteData)) {
      const pastedOtp = pasteData.slice(0, length);
      onChange(pastedOtp);
      const nextIndex = Math.min(pastedOtp.length, length - 1);
      inputsRef.current[nextIndex]?.focus();
    }
  };

  return (
    <div role="group" aria-label={`${length}-digit code`} className="flex items-center justify-center gap-1.5 sm:gap-2">
      {Array.from({ length }).map((_, idx) => (
        <input
          key={idx}
          ref={el => {
            inputsRef.current[idx] = el;
          }}
          type="text"
          inputMode="numeric"
          autoComplete={idx === 0 ? 'one-time-code' : 'off'}
          aria-label={`Digit ${idx + 1} of ${length}`}
          autoFocus={idx === 0}
          maxLength={1}
          disabled={disabled}
          value={value[idx] || ''}
          onChange={e => handleChange(e, idx)}
          onKeyDown={e => handleKeyDown(e, idx)}
          onPaste={handlePaste}
          className="h-14 w-full min-w-0 max-w-[52px] rounded-[14px] border border-ovs-crm-border bg-white text-center text-xl font-bold text-ovs-crm-text-primary transition-[box-shadow,border-color] hover:border-ovs-crm-border-strong focus:border-ovs-crm-ink/30 focus:outline-none focus:ring-2 focus:ring-ovs-crm-ink/15 disabled:bg-ovs-crm-surface-inset"
        />
      ))}
    </div>
  );
}

export function PinPadInput({
  value = '',
  onChange,
  length = 4,
  disabled = false,
}: {
  value: string;
  onChange: (val: string) => void;
  length?: number;
  disabled?: boolean;
}) {
  const handleDigit = (digit: string) => {
    if (value.length < length) {
      onChange(value + digit);
    }
  };

  const keyClasses =
    'flex h-14 w-full cursor-pointer select-none items-center justify-center rounded-[16px] border border-ovs-crm-border bg-white text-[18px] font-bold text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-surface-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25';

  return (
    <div className="space-y-5">
      {/* Masked dots */}
      <div className="flex items-center justify-center gap-4">
        {Array.from({ length }).map((_, idx) => (
          <div
            key={idx}
            className={`h-4 w-4 rounded-full border-2 ${value[idx] ? 'border-ovs-crm-ink bg-ovs-crm-ink' : 'border-ovs-crm-border-strong bg-white'}`}
          />
        ))}
      </div>

      <div className="mx-auto grid max-w-[280px] grid-cols-3 gap-3">
        {['1', '2', '3', '4', '5', '6', '7', '8', '9'].map(num => (
          <button key={num} type="button" disabled={disabled} onClick={() => handleDigit(num)} className={keyClasses}>
            {num}
          </button>
        ))}
        <button type="button" disabled={disabled} onClick={() => onChange('')} className={`${keyClasses} !text-[12px] text-ovs-crm-text-secondary`}>
          Clear
        </button>
        <button type="button" disabled={disabled} onClick={() => handleDigit('0')} className={keyClasses}>
          0
        </button>
        <button type="button" disabled={disabled} onClick={() => onChange(value.slice(0, -1))} aria-label="Delete last digit" className={keyClasses}>
          <Delete className="h-5 w-5" />
        </button>
      </div>
    </div>
  );
}
