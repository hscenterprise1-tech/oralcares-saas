import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight, Check, Rocket } from 'lucide-react';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';
import type { SetupSection } from './types';

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

/**
 * A new clinic's steps to its first patient. The dashboard shows only a small button with the count; the
 * steps open in a popup, done ones ticked and the next one standing out.
 */
export function SetupChecklist({ steps }: { steps: NonNullable<SetupSection['steps']> }) {
  const done = steps.filter((step) => step.done).length;
  const next = steps.find((step) => !step.done)?.id;
  const [open, setOpen] = useState(false);

  return (
    <>
      <button type="button" onClick={() => setOpen(true)} aria-haspopup="dialog" className={cn('mt-4 inline-flex min-h-11 items-center gap-2 rounded-full bg-white px-4 text-[13.5px] font-bold text-[#0B5F5B] hover:bg-[#F0FDFA]', FOCUS)}>
        <Rocket className="h-4 w-4" aria-hidden="true" />
        Clinic setup: {done} of {steps.length} done
      </button>
      <Modal open={open} onOpenChange={setOpen} title="Get your clinic ready" description={`${done} of ${steps.length} done`}>
        <div role="progressbar" aria-label="Setup done" aria-valuemin={0} aria-valuemax={steps.length} aria-valuenow={done} className="h-3 overflow-hidden rounded-full bg-[#E6F1F3]">
          <div className="h-full rounded-full bg-gradient-to-r from-[#0F766E] to-[#22C55E]" style={{ width: `${(done / steps.length) * 100}%` }} />
        </div>

        <ol className="mt-4 space-y-2.5">
          {steps.map((step, index) => {
            const current = step.id === next;
            const body = (
              <>
                <span
                  aria-hidden="true"
                  className={cn(
                    'grid h-9 w-9 shrink-0 place-items-center rounded-full text-[14px] font-bold',
                    step.done ? 'bg-[#16A34A] text-white' : current ? 'bg-[#0F766E] text-white' : 'bg-white text-[#475569] ring-1 ring-inset ring-[#CBD5E1]',
                  )}
                >
                  {step.done ? <Check className="h-5 w-5" /> : index + 1}
                </span>
                <span className="min-w-0 flex-1">
                  <span className={cn('block text-[14.5px] font-semibold leading-5', step.done ? 'text-[#166534]' : 'text-[#10132B]')}>
                    {step.title}
                    {step.done && <span className="sr-only"> (done)</span>}
                  </span>
                  {!step.done && <span className="block text-[13px] leading-[18px] text-[#5B6478]">{step.detail}</span>}
                </span>
                {!step.done && step.href && <ArrowRight className="h-4 w-4 shrink-0 text-[#0A6C75]" aria-hidden="true" />}
              </>
            );
            const row = cn('flex min-h-[56px] items-center gap-3 rounded-2xl px-3.5 py-2.5', step.done ? 'bg-[#F0FDF4]' : current ? 'bg-[#E6F6F5] ring-1 ring-inset ring-[#0F766E]/30' : 'bg-[#F8FAFC]');

            return (
              <li key={step.id}>
                {!step.done && step.href ? (
                  <Link href={step.href} className={cn(row, 'hover:brightness-95', FOCUS)}>
                    {body}
                  </Link>
                ) : (
                  <div className={row}>{body}</div>
                )}
              </li>
            );
          })}
        </ol>
      </Modal>
    </>
  );
}
