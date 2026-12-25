import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Canvas } from '@/pages/ClinicPortal/CommandCenter/ios';
import { DashboardView } from './DashboardView';
import type { DashboardProps } from './types';

/** The one Dashboard of the clinic portal, for every member. What it shows follows their permissions. */
export default function Dashboard(props: DashboardProps) {
    return (
        <ClinicPortalShell title={props.title}>
            <Canvas>
                <DashboardView {...props} />
            </Canvas>
        </ClinicPortalShell>
    );
}
