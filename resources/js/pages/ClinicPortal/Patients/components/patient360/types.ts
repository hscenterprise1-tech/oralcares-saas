import type { PhysioCare } from '@/clinic/patients/PhysioCare';

/**
 * Patient 360's contract, as `Patient360Controller@show` and
 * `Patient360Summary` send it. The server is the contract: a field the user
 * may not see arrives empty or null, never hidden here.
 */

export type Patient360Identity = {
  id: number;
  name: string;
  first_name: string | null;
  uhid: string | null;
  age: number | null;
  gender: string | null;
  blood_group: string | null;
  date_of_birth?: string | null;
  /** The full number only for members whose work is contacting patients. */
  phone: string | null;
  phone_last_digits: string | null;
  email: string | null;
  /** The stored lifecycle value; only merged is shown. */
  status: string;
  registered_on: string | null;
  /** The branch of the last visit, among the member's branches. */
  branch: string | null;
  last_visit_on: string | null;
  /** Where the patient was registered, when it is one of the member's branches. */
  registered_branch: string | null;
  /** The assigned doctor (`current_practitioner_id`). */
  practitioner: string | null;
};

export type NextAppointment = {
  id: number;
  date: string;
  date_label: string;
  time_label: string;
  is_today: boolean;
  practitioner: string | null;
  branch: string | null;
  status: string | null;
};

export type Patient360State = {
  last_visit: string | null;
  next_appointment: NextAppointment | null;
  /** Null when the member may not see money. */
  outstanding: number | null;
  episode: { kind: string; title: string; done: number; total: number | null; id: number; status: string } | null;
};

export type Patient360Context = {
  allergies: string[];
  /** Staff-recorded precautions (`manual`, `flag`), most severe first; who recorded each where that was stored. */
  alerts: { id: number; text: string; severity: string | null; type: string; recorded_on: string | null; recorded_by: string | null }[];
  conditions: { diagnosed: { description: string; code: string | null; status: string; noted_on: string | null }[]; reported: string[]; flags: string[] };
  medications: {
    prescribed: { name: string; dosage: string | null; frequency: string | null; duration: string | null; prescribed_on: string | null }[];
    reported: string[];
  };
  /** Medical-history conditions (clinical entries of kind `condition`), most severe first; clinical roles only. */
  medical_conditions: MedicalCondition[];
  /** "No known allergy" was confirmed. */
  no_known_allergy?: boolean;
  /** The medical history's notes (clinical roles only). */
  medical_notes: string | null;
  medical_notes_updated_on: string | null;
  medical_notes_updated_by: string | null;
  /** Whether conditions and medicines were sent at all (clinical roles). */
  clinical: boolean;
  /** Whether allergies and alerts were sent at all: not to billing or accounts. */
  safety: boolean;
};

export type MedicalCondition = {
  key: string | null;
  label: string;
  severity: string | null;
  /** registration (reported at the desk) · clinical (recorded by clinical staff) · backfill (older records) */
  source: string;
  recorded_on: string | null;
  recorded_by: string | null;
};

/** The condition editor (`PUT …/clinical-entries/condition`), for members who may write this patient's clinical record. */
export type ConditionEditor = {
  url: string;
  options: { key: string; name: string; severity: string | null }[];
  severities: string[];
  /** False where the clinic records conditions only from its list: no typed names (the endpoint refuses them too). */
  custom_allowed: boolean;
};

export type SafetyEditor = { alerts: string; resolve: string; notes: string; severities: string[] };

/** Address, preferred channel and emergency contact; addresses and full numbers follow the contact rule. */
export type Patient360Profile = {
  address: string | null;
  city?: string | null;
  state?: string | null;
  pincode?: string | null;
  preferred_channel: string | null;
  alternate_phone: string | null;
  emergency_contact: { name: string | null; phone: string | null; phone_last_digits: string | null } | null;
  contact_visible: boolean;
};

export type Patient360Document = {
  id: number;
  name: string;
  category: string;
  date: string | null;
  uploaded_by: string | null;
  source: string;
  file_type: string;
  size: number | null;
  status: string;
  preview_url: string | null;
  download_url: string | null;
};

export type ActiveCareItem = {
  id: number;
  title: string;
  specialty: string | null;
  status: string;
  practitioner: { id: number; name: string } | null;
  progress: { done: number; total: number | null; unit: 'sessions' | 'stages' };
  next_stage: { id: number; name: string; status: string } | null;
  started_at: string | null;
};

export type Patient360Overview = {
  summary: {
    /** Null for members who may not see appointments. */
    appointments: { upcoming: number; attended: number; missed: number } | null;
    /** Null for members who may not see money. */
    finance: { billed: number; paid: number; outstanding: number; bills: number; refunded?: number } | null;
  };
  /** The latest documents this member may open; null when they may not open Documents. */
  documents: Patient360Document[] | null;
  /** Physiotherapy at a glance (`PhysioCareSummary`); null outside physiotherapy clinics. */
  physio_care: PhysioCare | null;
  /** Treatment photos for the side-by-side card; null without access to clinical files. */
  before_after: {
    before: { id: number; name: string; date: string | null; teeth: number[]; url: string }[];
    after: { id: number; name: string; date: string | null; teeth: number[]; url: string }[];
  } | null;
  /** Packages this member may bill; null otherwise. */
  packages: { items: { id: number; name: string; price: number; includes: string[] }[]; bill_url: string } | null;
  /** Money left in advance (`PatientAdvanceSummary`); null for members who do not handle money. */
  advance: {
    balance: number;
    entries: { id: number; returned: boolean; amount: number; method: string; receipt: string; date: string }[];
    bills: { id: number; number: string | null; due: number }[];
    methods: { value: string; label: string }[];
    take_url: string | null;
    use_url: string | null;
    return_url: string | null;
  } | null;
  /** Family at the same clinic (`PatientFamily`); the add and remove addresses are null without edit rights. */
  family: {
    /** A relative outside the viewer's scope arrives as the relation alone. */
    members: { link_id: number; patient_id: number | null; name: string | null; uhid: string | null; relation: string; due: number | null; url: string | null }[];
    add_url: string | null;
    remove_url: string | null;
    search_url: string;
    relations: { value: string; label: string }[];
  };
  current: {
    care_streams: unknown[];
    active_care: ActiveCareItem[];
    open_consultation: { id: number; encounter_number: string | null } | null;
  };
  next: {
    appointment: NextAppointment | null;
    follow_up: { id: number; due_on: string; reason: string | null; practitioner: string | null; status: string; overdue: boolean } | null;
    investigations: { name: string; status: string; category: string; url: string | null }[];
    payments: { id: number; number: string | null; outstanding: number }[];
  };
  recent: {
    consultation: { id: number; number: string | null; date: string | null; practitioner: string | null; complaint: string | null; diagnosis: string | null; other_diagnoses?: string[]; procedures?: string[]; signed: boolean; url: string | null } | null;
    prescription: { number: string | null; date: string | null; practitioner: string | null; status: string; medicines: string[]; print_url: string | null } | null;
    investigation: { name: string; status: string; date: string | null; summary: string | null; is_abnormal: boolean; url: string | null } | null;
    procedure: { name: string; tooth: number | string | null; date: string | null } | null;
  };
};

export type Patient360Section = { key: string; label: string; group: string; built: boolean };

export type Patient360Zone = { key: 'overview' | 'clinical' | 'cases' | 'visits' | 'docs' | 'billing' | 'timeline'; label: string; sections: string[] };

/** The dentist's six sections (`Patient360SectionPolicy::DOCTOR_TABS`): each with the open sections it is drawn from. */
export type Patient360DoctorTab = {
  key: 'overview' | 'records' | 'chart' | 'plans' | 'prescriptions' | 'files';
  label: string;
  sections: string[];
};

/** The dentist's header and Today card (`Patient360DoctorVisit`): today's queue entry and how often the patient came. */
export type Patient360DoctorVisit = {
  today: {
    token: number;
    status: 'waiting' | 'called' | 'in_consultation' | 'completed';
    checked_in_at: string | null;
    wait_minutes: number | null;
    reason: string | null;
    doctor: string | null;
    for_another_doctor: boolean;
    signed: boolean;
  } | null;
  visits: number;
  registration_type: 'new' | 'repeat' | null;
  pending_investigations: number;
};

export type CaseStatus = 'active' | 'completion_recommended' | 'closed';

/** One open case on the Active Cases bar; never the internal case number. */
export type ActiveCase = {
  id: number;
  module: 'dental' | 'physio' | 'general';
  specialty: string;
  title: string;
  status: CaseStatus;
  lead: string | null;
  opened_at: string | null;
  summary: string[];
};

/** A visit (`patient_visits`) or a booking the patient never came for. */
export type HistoryRow =
  | {
      kind: 'visit';
      id: number;
      date: string | null;
      time_label: string | null;
      practitioner: string | null;
      branch: string | null;
      status: string;
      /** Whether the patient came: registered-only and cancelled visits are not attendance. */
      attended: boolean;
      case_number: string | null;
      registration_type: 'new' | 'repeat' | null;
      visit_type: string | null;
      reason: string | null;
      /** The booking's time when the visit came from one. */
      booked_for: string | null;
      /** Clinical roles only. */
      consultation: { number: string | null; status: string; url: string | null } | null;
      calendar_url: string | null;
    }
  | {
      kind: 'booking';
      id: number;
      date: string;
      time_label: string | null;
      practitioner: string | null;
      branch: string | null;
      /** missed · cancelled · not_attended · no_visit_recorded */
      status: string;
      attended: false;
      type: string | null;
      calendar_url: string | null;
    };

export type VisitsPage = {
  data: HistoryRow[];
  meta: { page: number; last_page: number; total: number };
  counts: { visits: number; not_attended: number };
};

export type Patient360Action = {
  key: string;
  label: string;
  kind: 'primary' | 'desk' | 'more';
  /** Whether its page or section is built; only these are offered. */
  available: boolean;
  url?: string;
  method?: string;
  section?: string;
};

export type Patient360RoleTab = { key: 'overview' | 'clinical' | 'treatment' | 'visits' | 'billing' | 'papers' | 'activity'; label: string; sections: string[] };
export type Patient360Props = {
  patient: Patient360Identity;
  state: Patient360State;
  context: Patient360Context;
  profile: Patient360Profile;
  practitioners: { id: number; name: string; specialty: string | null }[];
  /** Deferred: undefined until it arrives. */
  overview?: Patient360Overview;
  /** Each open section's first page, keyed by endpoint name, exactly as its endpoint answers it. */
  preloaded?: Record<string, unknown>;
  lens: {
    persona: string;
    default_section: string;
    owner: boolean;
    owner_mode: boolean;
    /** How this member may take each governed action: `direct` (owner), `request`, or null. */
    governance: Record<string, 'direct' | 'request' | null>;
    /** Requests already waiting on the owner, as "action:target". */
    open_requests: string[];
    fields: { clinical: boolean; clinical_write: boolean; financial: boolean; refunds: boolean; investigation_results: boolean; dental: boolean; physio: boolean; appointments: boolean; prescription_print: boolean };
  };
  sections: Patient360Section[];
  /** The seven zones (`Patient360SectionPolicy::ZONES`) this member gets, each with its open sections. */
  zones: Patient360Zone[];
  /** A dentist's six sections, shown in place of the zones; null for every other role. */
  doctor_tabs: Patient360DoctorTab[] | null;
  doctor_visit: Patient360DoctorVisit | null;
  /** Everyone but a dentist: their role's tabs, and the patient's place in today's queue. */
  role_tabs: Patient360RoleTab[] | null;
  role_today: Patient360DoctorVisit | null;
  /** `Patient360Printables`: what this member may print or send, fetched when opened. */
  print_send_url: string;
  /** The one medical-history form; null when this member may not write it. */
  medical_editor: { url: string; custom_allowed: boolean } | null;
  /** The persistent Active Cases bar: open cases of the modules the clinic offers. */
  active_cases: ActiveCase[];
  open_section: string;
  actions: Patient360Action[];
  /** Section endpoints, by section key (`visits`, ...), and the governance endpoints. */
  endpoints: Record<string, string | null>;
  /** `bills`: the Billing register filtered to this patient, for members it admits. */
  links: { index: string; bills: string | null; calendar?: string | null };
  condition_editor: ConditionEditor | null;
  /** Managing alerts and notes (`PatientSafetyController`); `resolve` holds `__ALERT__` for the alert id. */
  safety_editor: SafetyEditor | null;
  /** Opening the record to another branch: null without the right, or when every branch already can. */
  branch_share?: { list_url: string; url: string; remove_url: string } | null;
};
