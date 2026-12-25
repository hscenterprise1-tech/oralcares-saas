import type { ReactNode } from 'react';
import { clinicDisplayName, useClinicShared } from '@/clinic/context';
import { useDentalLook } from './dental';
import { HospitalHero } from '@/pages/ClinicPortal/CommandCenter/hospital';

/** The Owner Dashboard's greeting banner for the other dental role homes. Physio keeps its own headers. */
export function useDentalGreeting(): boolean {
    return useDentalLook();
}

/**
 * For a page that is only some people's home (Billing, Lab work): greet there, never for someone who has a
 * Dashboard of their own, so the page keeps one heading.
 */
export function useGreetsAtHome(): boolean {
    const dental = useDentalLook();
    const { clinic } = useClinicShared();

    return dental && !clinic?.navigation.some((item) => item.key === 'dashboard');
}

export function RoleGreeting({ note, children }: { note?: ReactNode; children?: ReactNode }) {
    const { auth, clinic } = useClinicShared();

    return (
        <HospitalHero name={auth.user?.name ?? null} clinicName={clinic ? clinicDisplayName(clinic) : null} waiting={null} note={note}>
            {children}
        </HospitalHero>
    );
}
