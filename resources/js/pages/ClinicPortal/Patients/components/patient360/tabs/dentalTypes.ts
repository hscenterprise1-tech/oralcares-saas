/*
 * The dental record as `Patient360DentalWorkspace` sends it. Three views come
 * from the server by role: clinical (everything), the front desk (what is under
 * way and lab status) and billing (plans and estimates).
 */

import type { ImageEntry, ImagingTools } from './ImagingPanel';

type StateStyle = { label: string; fill: string; stroke: string };

export type PlanItem = {
  id: number;
  description: string;
  tooth: string | number | null;
  surfaces: string[];
  status: string;
  price: number | null;
  completed_at: string | null;
  billed: boolean | null;
  complete_url: string | null;
  /** What the doctor decided about the treatment, and when it was started (clinical view only). */
  started_at?: string | null;
  priority?: string | null;
  duration?: string | null;
  remarks?: string | null;
  diagnosis?: string | null;
  sittings?: number | null;
  sittings_done?: number;
  /** Every sitting planned is done, and the doctor has not signed the treatment off yet. */
  ready_to_complete?: boolean;
  /** Each sitting's own record (no amounts). */
  sitting_log?: SittingRecord[];
  /** The doctor's sign-off, once the treatment is complete. */
  completion?: TreatmentCompletion | null;
};

export type SittingRecord = {
  /** What was filed in this sitting's visit for its tooth. */
  images?: { id: number; label: string; taken_on: string | null; url: string | null }[];
  /** What the same visit charted on this tooth, and the prescriptions written in it. */
  chart?: { label: string; surfaces: string[] }[];
  prescriptions?: { number: string | null; print_url: string }[];
  number: number;
  stage: string;
  at: string | null;
  doctor: string | null;
  note: string | null;
  materials: string | null;
  next_plan: string | null;
  next_instructions: string | null;
  next_visit_on: string | null;
};

export type TreatmentCompletion = {
  at: string | null;
  doctor: string | null;
  outcome: string | null;
  outcome_label: string | null;
  final_notes: string | null;
  post_instructions: string | null;
  follow_up_on: string | null;
};

/** How the patient's agreement to a plan was recorded: apart from the clinical start of any treatment. */
export type PlanConsent = { method: string | null; by: string | null; type: string | null; withdrawn: boolean };

export type DentalPlan = {
  id: number;
  title: string;
  status: string;
  author: string | null;
  created_at: string | null;
  accepted_at: string | null;
  presented_at?: string | null;
  referred_to?: string | null;
  status_reason?: string | null;
  consent?: PlanConsent | null;
  /** The next booked visit, while an accepted plan has not begun. */
  scheduled_for?: string | null;
  done: number;
  total: number;
  estimate?: { total: number; done: number; priced: boolean } | null;
  actions?: {
    estimate_url?: string | null;
    present_url?: string | null;
    refer_url?: string | null;
    can_record_consent?: boolean;
    accept_url: string | null;
    pause_url: string | null;
    resume_url: string | null;
    decline_url: string | null;
    cancel_url: string | null;
  };
  items: PlanItem[];
};

export type EndoRecord = {
  id: number;
  tooth_number: number;
  status: string;
  stage: string;
  pulp_status: string | null;
  periapical_status: string | null;
  diagnosis: string | null;
  canals: { name: string; working_length?: number | string }[];
  obturation_technique: string | null;
  obturation_material: string | null;
  obturated_on: string | null;
  temporary_restoration: string | null;
  permanent_restoration: string | null;
  review_on: string | null;
  notes: string | null;
  by: string | null;
  started_at: string | null;
};

export type ImplantRecordRow = {
  id: number;
  tooth_number: number;
  status: string;
  system: string | null;
  diameter_mm: number | null;
  length_mm: number | null;
  lot_number: string | null;
  placed_on: string | null;
  insertion_torque_ncm: number | null;
  integration_status: string | null;
  abutment: string | null;
  abutment_on: string | null;
  crown_status: string | null;
  crown_on: string | null;
  review_on: string | null;
  complications: string | null;
  notes: string | null;
  by: string | null;
};

export type OrthoCaseRow = {
  id: number;
  status: string;
  arches: string;
  appliance_label: string;
  bracket_system: string | null;
  phase: string;
  diagnosis: string | null;
  estimated_months: number | null;
  bracketed_teeth: number[];
  notes: string | null;
  started_on: string | null;
  months_in: number | null;
  by: string | null;
  visits: { id: number; date: string | null; phase: string | null; upper_wire: string | null; lower_wire: string | null; adjustments: string | null; elastics: string | null; next_visit_weeks: number | null; by: string | null }[];
};

export type LabRow = {
  id?: number;
  number?: string | null;
  restoration?: string;
  laboratory?: string | null;
  lab?: string | null;
  status?: string;
  status_label?: string;
  due?: string | null;
  teeth?: number[];
  shade?: string | null;
  material?: string | null;
  notes?: string | null;
  cancellation_reason?: string | null;
  steps?: { step: string; url: string }[];
};

export type DentalPayload = {
  view: 'clinical' | 'operational' | 'financial';
  states: Record<string, string>;
  state_styles: Record<string, StateStyle>;
  ongoing?: { key: string; tooth: number | null; procedure: string; status: string; state: string; next_step?: string; source: string; price?: number | null }[];
  summary?: {
    charted: number;
    dmft: { decayed: number; missing: number; filled: number; total: number };
    open_plans: number;
    items_to_do: number;
    estimate_to_do: number | null;
  };
  teeth?: { tooth: number; status: string; surfaces: string[]; notes: string | null; updated_at: string | null }[];
  conditions?: Record<string, { label: string; surface: boolean }>;
  plans?: DentalPlan[];
  procedures?: { name: string; tooth: number | string | null; surfaces: string[]; date: string | null; consultation: string | null; billed: boolean }[];
  imaging?: { name: string; status: string; summary: string | null; is_abnormal: boolean; date: string | null; teeth: number[] }[];
  /** Every X-ray and photo, newest taken first (`ImageRecord::row`). */
  images?: ImageEntry[];
  imaging_tools?: ImagingTools;
  lab?: LabRow[];
  endodontic?: EndoRecord[];
  implants?: ImplantRecordRow[];
  orthodontic?: OrthoCaseRow | null;
  periodontal?: { latest: { recorded_on?: string; stage?: string | null; grade?: string | null; extent?: string | null } | null };
  recall?: { open: { id: number; due_on: string; reason: string | null; practitioner: string | null; status: string }[] };
  follow_ups?: { id: number; due_on: string; reason: string | null; status: string }[];
  open_consultation?: { id: number; number: string | null; url: string } | null;
  outstanding?: number | null;
  /** Clinical view: `tooth` holds tooth 0, to be replaced with the one asked about. */
  links?: { tooth: string; chart: string | null; plans: string | null };
};

/** Plans arrive in two shapes (clinical and operational); this makes them one. */
export function normalize(payload: DentalPayload): DentalPayload {
  const raw = payload.plans as unknown as (Omit<Partial<DentalPlan>, 'items'> & { items: (Partial<PlanItem> & { procedure?: string })[] })[] | undefined;

  return {
    ...payload,
    plans: raw?.map((plan) => {
      const items = plan.items.map((item) => ({
        id: item.id as number,
        description: item.description ?? item.procedure ?? '',
        tooth: item.tooth ?? null,
        surfaces: item.surfaces ?? [],
        status: item.status ?? 'planned',
        price: item.price ?? null,
        completed_at: item.completed_at ?? null,
        billed: item.billed ?? null,
        complete_url: item.complete_url ?? null,
        started_at: item.started_at ?? null,
        priority: item.priority ?? null,
        duration: item.duration ?? null,
        remarks: item.remarks ?? null,
        diagnosis: item.diagnosis ?? null,
        sittings: item.sittings ?? null,
        sittings_done: item.sittings_done ?? 0,
        ready_to_complete: item.ready_to_complete ?? false,
        sitting_log: item.sitting_log ?? [],
        completion: item.completion ?? null,
      }));

      return {
        id: plan.id as number,
        title: plan.title ?? '',
        status: plan.status ?? 'proposed',
        author: plan.author ?? null,
        created_at: plan.created_at ?? null,
        accepted_at: plan.accepted_at ?? null,
        presented_at: plan.presented_at ?? null,
        referred_to: plan.referred_to ?? null,
        status_reason: plan.status_reason ?? null,
        consent: plan.consent ?? null,
        scheduled_for: plan.scheduled_for ?? null,
        done: plan.done ?? items.filter((item) => item.status === 'completed').length,
        total: plan.total ?? items.length,
        estimate: plan.estimate ?? null,
        actions: plan.actions,
        items,
      };
    }),
  };
}
