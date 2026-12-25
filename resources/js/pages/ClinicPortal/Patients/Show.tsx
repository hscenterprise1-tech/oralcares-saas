import { useMemo } from 'react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { PatientRecord } from './components/patient360/record/PatientRecord';
import type { Patient360Props } from './components/patient360/types';
import { Patient360DataProvider } from './components/patient360/v2/store';

/**
 * Patient 360: one record for every role (`record/PatientRecord`). The server
 * decides every section a member may open; each section endpoint is fetched
 * once, together, on arrival, so a tab opens with its data already there.
 */
export default function PatientShow(props: Patient360Props) {
  return (
    <ClinicPortalShell title={props.patient.name}>
      <Record {...props} />
    </ClinicPortalShell>
  );
}

function Record(props: Patient360Props) {
  const { sections, endpoints } = props;

  const prefetch = useMemo(
    () =>
      sections
        .filter((section) => section.built && section.key !== 'overview')
        .map((section) => endpoints[section.key])
        .filter((url): url is string => Boolean(url)),
    [sections, endpoints],
  );
  const initial = useMemo(
    () => Object.fromEntries(Object.entries(props.preloaded ?? {}).flatMap(([key, data]) => (endpoints[key] ? [[endpoints[key] as string, data]] : []))),
    [props.preloaded, endpoints],
  );

  return (
    <Patient360DataProvider prefetch={prefetch} initial={initial}>
      <PatientRecord props={props} />
    </Patient360DataProvider>
  );
}
