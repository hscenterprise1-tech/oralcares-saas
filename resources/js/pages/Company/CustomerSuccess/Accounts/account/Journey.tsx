import React from 'react';
import { AlertTriangle, Check } from 'lucide-react';
import { csToneHex, washStyle, type CsStatusTone } from '@/pages/Company/design';

/*
 * From the won deal to a working clinic, as one line of equal steps. The system
 * records every step itself, so nothing here is pressed.
 */

export interface JourneyStep {
  key: string;
  label: string;
  state: 'done' | 'current' | 'waiting' | 'failed';
  detail: string;
}

const TONE: Record<JourneyStep['state'], CsStatusTone> = { done: 'good', current: 'info', waiting: 'neutral', failed: 'bad' };

export function Journey({ steps }: { steps: JourneyStep[] }) {
  if (steps.length === 0) return null;

  return (
    <ol aria-label="From sale to working clinic" className="grid auto-rows-fr grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-6">
      {steps.map((step, index) => {
        const hue = csToneHex(TONE[step.state]);

        return (
          <li key={step.key} aria-current={step.state === 'current' ? 'step' : undefined} className="flex min-w-0 flex-col rounded-[20px] p-3" style={washStyle(hue, step.state === 'waiting' ? 7 : 14)}>
            <span className="grid h-7 w-7 place-items-center rounded-full text-[12px] font-bold text-white" style={{ background: hue }}>
              {step.state === 'done' ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : step.state === 'failed' ? <AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" /> : index + 1}
            </span>
            <span className="mt-2 truncate text-[12.5px] font-semibold leading-[17px] text-ovs-crm-text-primary">{step.label}</span>
            <span className="line-clamp-2 break-words text-[11.5px] leading-[15px] text-ovs-crm-text-secondary" title={step.detail}>
              {step.detail}
            </span>
          </li>
        );
      })}
    </ol>
  );
}
