import { RotateCcw, UserPlus } from 'lucide-react';
import { PButton } from '@/clinic/patients/kit';

/** The walk-in starts: New Case and Repeat Case, each opening the one intake (`ReceptionIntakeDialog`). */
export function CaseButtons({ canRegister, onNewCase, onRepeatCase }: { canRegister: boolean; onNewCase: () => void; onRepeatCase: () => void }) {
  return (
    <div role="group" aria-label="Walk-in patient" className="flex flex-wrap gap-2">
      {canRegister && (
        <PButton icon={UserPlus} onClick={onNewCase}>
          New Case
        </PButton>
      )}
      <PButton icon={RotateCcw} onClick={onRepeatCase}>
        Repeat Case
      </PButton>
    </div>
  );
}
