import { useClinicShared } from '@/clinic/context';

/** A dental clinic gets the OralCares Apple look. Physio keeps its own. */
export function useDentalLook(): boolean {
    const extensions = useClinicShared().clinic?.extensions ?? [];

    return extensions.includes('odontogram') && !extensions.includes('session_packages');
}
