import { useMemo } from 'react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import type { Patient360Props } from './components/patient360/types';
import { RolePatient360 } from './components/patient360/role/RoleView';
import { DoctorPatient360 } from './components/patient360/v2/DoctorView';
import { Patient360DataProvider } from './components/patient360/v2/store';

/**
 * Patient 360. A dentist (`doctor_tabs` sent) reads the patient through six
 * clinical sections (`v2/DoctorView`); every other role gets the tabs of its
 * own work (`role/RoleView`: desk, billing, owner). The server decides every
 * section a member may open; each section endpoint is fetched once, together,
 * on arrival, so a tab opens at once with its data already there.
 */
export default function PatientShow(props: Patient360Props) {
  return (
    <ClinicPortalShell title={props.patient.name}>
      <Patient360 {...props} />
    </ClinicPortalShell>
  );
}

function Patient360(props: Patient360Props) {
  const { zones, endpoints } = props;

  const prefetch = useMemo(() => {
    const keys = new Set<string>(zones.flatMap((item) => item.sections));
    if (zones.some((item) => item.key === 'cases')) {
      keys.add('cases');
    }

    return Array.from(keys)
      .map((key) => endpoints[key])
      .filter((url): url is string => Boolean(url));
  }, [zones, endpoints]);

  const initial = useMemo(
    () => Object.fromEntries(Object.entries(props.preloaded ?? {}).flatMap(([key, data]) => (endpoints[key] ? [[endpoints[key] as string, data]] : []))),
    [props.preloaded, endpoints],
  );

  return (
    <Patient360DataProvider prefetch={prefetch} initial={initial}>
      {props.doctor_tabs?.length ? <DoctorPatient360 props={props} tabs={props.doctor_tabs} /> : <RolePatient360 props={props} tabs={props.role_tabs ?? []} />}
    </Patient360DataProvider>
  );
}
