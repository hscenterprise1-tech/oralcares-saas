import type { MedicalRecord } from '../shared/MedicalProfile';
import { useMemo } from 'react';
import type { ToothLook } from '@/clinic/ui/Odontogram';
import { markOf } from '@/clinic/ui/Odontogram';
import { normalize, type DentalPayload } from '../tabs/dentalTypes';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { humanize, type Paged } from '../v2/ui';

/*
 * The dentist's reading of the patient: the dental record and the few figures
 * the six sections share. Every value is the server's; nothing is estimated
 * here. The store fetches each address once, so asking again costs nothing.
 */

/** Figures shown beside a tab's name. */
export type Counts = Partial<Record<'records' | 'chart' | 'plans' | 'prescriptions' | 'files', number>>;

/** Plans that are over one way or another (`TreatmentPlan::CLOSED`). */
const CLOSED_PLANS = ['completed', 'declined', 'cancelled', 'referred'];

export function sectionOpen(props: Patient360Props, key: string): boolean {
  return (props.doctor_tabs ?? []).some((tab) => tab.sections.includes(key));
}

export function useDental(props: Patient360Props) {
  const state = useEndpoint<DentalPayload>(sectionOpen(props, 'dental') ? props.endpoints.dental : null);
  const data = useMemo(() => (state.data ? normalize(state.data) : null), [state.data]);

  return { ...state, data };
}

export const toothState = (data: DentalPayload | null, tooth: number): string => data?.states[String(tooth)] ?? 'healthy';

/** Teeth with something to show: a recorded condition or a state other than healthy. */
export function recordedTeeth(data: DentalPayload | null): number[] {
  if (!data) {
    return [];
  }
  const numbers = new Set<number>();
  Object.entries(data.states).forEach(([tooth, state]) => state !== 'healthy' && numbers.add(Number(tooth)));
  (data.teeth ?? []).forEach((row) => row.status !== 'sound' && numbers.add(row.tooth));

  return Array.from(numbers).sort((a, b) => a - b);
}

/** How a tooth is drawn: its findings on the surfaces or over the whole tooth, in the colour of its state. */
export function lookOf(data: DentalPayload | null, tooth: number): ToothLook {
  const key = toothState(data, tooth);
  const style = data?.state_styles[key];
  const row = data?.teeth?.find((item) => item.tooth === tooth);
  const definition = row ? data?.conditions?.[row.status] : undefined;
  const surfaces = row?.surfaces ?? [];
  const onSurfaces = Boolean(definition?.surface) && surfaces.length > 0;
  const stroke = style?.stroke ?? '#94A3B8';
  const charted = Boolean(row) && row?.status !== 'sound';

  return {
    stroke,
    fill: style?.fill ?? '#FFFFFF',
    surfaces: onSurfaces ? surfaces : [],
    surfaceFill: stroke,
    whole: Boolean(style) && !onSurfaces && (charted || key !== 'healthy'),
    mark: markOf(row?.status),
    label: [definition?.label ?? (row ? humanize(row.status) : null), onSurfaces ? `on ${surfaces.join('')}` : null, key !== 'healthy' ? style?.label : null].filter(Boolean).join(' · ') || 'Nothing recorded',
  };
}

const KIND = ['', 'central incisor', 'lateral incisor', 'canine', 'first premolar', 'second premolar', 'first molar', 'second molar', 'third molar'];
const CHILD_KIND = ['', 'central incisor', 'lateral incisor', 'canine', 'first molar', 'second molar'];

export function toothName(tooth: number): string {
  const quadrant = Math.floor(tooth / 10);
  const upper = [1, 2, 5, 6].includes(quadrant);
  const right = [1, 4, 5, 8].includes(quadrant);

  return `${upper ? 'Upper' : 'Lower'} ${right ? 'right' : 'left'} ${quadrant >= 5 ? `milk ${CHILD_KIND[tooth % 10]}` : KIND[tooth % 10]}`;
}

/** The figures on the section tabs; a figure appears only once its record has arrived. */
export function useCounts(props: Patient360Props): Counts {
  const { endpoints } = props;
  const dental = useDental(props);
  const consultations = useEndpoint<Paged<unknown>>(sectionOpen(props, 'clinical') ? endpoints.clinical : null);
  const prescriptions = useEndpoint<Paged<unknown>>(sectionOpen(props, 'prescriptions') ? endpoints.prescriptions : null);
  const documents = useEndpoint<Paged<unknown>>(sectionOpen(props, 'documents') ? endpoints.documents : null);

  return {
    records: consultations.data?.meta.total,
    chart: recordedTeeth(dental.data).length,
    plans: (dental.data?.plans ?? []).filter((plan) => !CLOSED_PLANS.includes(plan.status)).length,
    prescriptions: prescriptions.data?.meta.total,
    files: documents.data?.meta.total,
  };
}

/** The patient's medical history as the shared cards and form read it. */
export function medicalRecordOf(props: Patient360Props): MedicalRecord {
  const { context, patient } = props;

  return {
    conditions: (context.medical_conditions ?? []).map((row) => ({ key: row.key, label: row.label, recorded_on: row.recorded_on, recorded_by: row.recorded_by })),
    alerts: context.alerts,
    medications: context.medications.reported,
    allergies: context.allergies,
    no_known_allergy: Boolean(context.no_known_allergy),
    blood_group: patient.blood_group,
    notes: context.medical_notes,
    notes_by: context.medical_notes_updated_by,
    notes_on: context.medical_notes_updated_on,
  };
}
