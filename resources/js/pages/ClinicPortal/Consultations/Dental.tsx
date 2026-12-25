import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ArrowRight, CalendarCheck2, Check, ClipboardList, FileText, FlaskConical, History, MessageSquareText, Pencil, Pill, Plus, Printer, Search, ShieldAlert, Smile, Stethoscope, UserRound, Wallet, Wrench, X, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { BTN, BTN_PRIMARY, FOCUS, Pill as Badge } from '../Patients/components/patient360/v2/ui';
import { CarePanel } from './ClinicalPanels';
import { DentalSpecialty, type SpecialtyData } from './DentalSpecialty';
import { openDraft, sealDraft } from './draftVault';
import { floorLabel, humanize } from '@/clinic/ui/visuals';
import { MarkerLegend, Odontogram, dentitionFor, isChildTooth, type Dentition, type ToothLook } from '@/clinic/ui/Odontogram';
import { ToothPanel, lookOfCondition, toneOf, type Attach, type Condition, type SavedTooth } from './ToothPanel';
import { BLANK_DX, ContextStrip, DiagnosisPanel, ExaminationPanel, FIELD, Labelled, Panel, TreatmentDetails, toothName, type Dx, type ExamPart, type ExamRow, type VisitContext } from './DentalPanels';
import { Button, Modal } from './parts';
import { AcceptPlanDialog, CompleteTreatmentDialog, SignOffForm, blankSignOff, cleanSignOff, signOffBody, signOffReady, type SignOff } from '@/clinic/ui/PlanDialogs';
import { MedicalHistoryForm, hasMedicalHistory, type MedicalEditor, type MedicalRecord } from '../Patients/components/patient360/shared/MedicalProfile';
import { PrintSendDialog } from '../Patients/components/patient360/shared/PrintSend';
import { SaveStatus, type SaveState } from './VisitAside';
import { GumsSection, OrdersSection, VisitNav, VisitSummary, type NavGroup, type Periodontal, type VisitOrders } from './VisitLayout';
import { Happened, PART_KEY, VISIT_STEPS, WillHappen, stepFor, type Automation, type StepKey } from './VisitSteps';

type Service = { id: number; code: string | null; name: string; category: string | null; price: number | null; visits: number; step: number; stages: string[] };
/** Where a treatment of several visits stands (`DentalConsultation::progress`). */
type Progress = {
  sittings_total: number | null; sittings_done: number; next_stage: string | null; last_note: string | null; last_date: string | null;
  /** What the last sitting left for this one: the materials used, the work still to do, what the patient was told. */
  last_materials: string | null; last_plan: string | null; last_instructions: string | null;
  /** Every sitting planned is done; the treatment stays open until the doctor signs it off. */
  all_done: boolean;
  stages: { name: string; state: 'done' | 'next' | 'later' }[];
};
type PlanItem = { id: number; description: string; tooth: number | null; surfaces: string[]; price: number | null; visits: number; step: number; priority: string | null; duration: string | null; remarks: string | null; diagnosis: string | null; started_at: string | null; start_url: string | null; final_condition: string | null } & Progress;
type Plan = { id: number; title: string; status: string; estimate_url: string; present_url: string | null; accept_url: string | null; can_record_consent: boolean; items: PlanItem[] };
/** Where a plan stands with the patient, in the words a doctor uses. */
const PLAN_LABEL: Record<string, string> = { proposed: 'Proposed', presented: 'Presented to patient', accepted: 'Accepted', active: 'In progress' };
const PLAN_TONE: Record<string, 'slate' | 'teal' | 'blue' | 'violet'> = { proposed: 'slate', presented: 'teal', accepted: 'blue', active: 'violet' };
type HistoryRow = { id: number; date: string | null; doctor: string | null; complaint: string | null; work: string[] };
type Booking = { duration: number; days: { date: string; times: string[] }[]; upcoming: { date: string; time: string }[] };
/** One medicine as it is written: strength, how much to give and when to take it travel with the line (route is kept, not edited here). */
type RxLine = { drug_name: string; dosage: string; frequency: string; duration: string; instructions: string | null; strength?: string | null; form?: string | null; quantity?: string | null; timing?: string | null; route?: string | null };
type RxTemplate = { key: string; label: string; lines: RxLine[] };
/** An earlier prescription of this patient (`DentalConsultation::previousPrescriptions`); a cancelled one is history only. */
type RxPrevious = { id: number; number: string | null; status: string; date: string | null; doctor: string | null; repeatable: boolean; cancellation_reason: string | null; print_url: string | null; items: RxLine[] };

/** `ConsultationController::renderDental` (`DentalConsultation::payload`): the server is the contract. */
type Props = {
  encounter: { id: number; number: string; started_at: string | null; doctor: string | null; branch: string | null; case_number: string | null; floor?: string | null };
  patient: { id: number; name: string; uhid: string | null; age: number | null; gender: string | null };
  visit: { specialty: string | null; type: string | null; reason: string | null } | null;
  dental: {
    consultation: { complaint: string | null; findings: string | null; advice: string | null; diagnoses: string[] };
    complaints: { key: string; label: string }[];
    /** Who the visit is for: doctor, booking, last visit, open plans. */
    context: VisitContext;
    /** The clinical examination's parts and what was recorded (`examination_findings`). */
    examination: { parts: ExamPart[]; regions: string[]; saved: ExamRow[] };
    /** The diagnoses recorded, with their teeth, severity, priority and proposed procedure; and the words to choose from. */
    diagnosis: {
      saved: { description: string; status: 'confirmed' | 'provisional'; teeth: number[]; severity: string | null; priority: string | null; procedure_id: number | null; procedure: string | null; notes: string | null }[];
      severities: { key: string; label: string }[];
      priorities: { key: string; label: string }[];
    };
    teeth: SavedTooth[];
    conditions: Record<string, Condition>;
    surfaces: Record<string, string>;
    services: Service[];
    plans: Plan[];
    /** Treatments begun on earlier visits and not finished. */
    continuing: ({ id: number; label: string; tooth: number | null; finish_url: string | null; final_condition: string | null } & Progress)[];
    /** How a treatment of several sittings can turn out, for the sign-off. */
    outcomes: { key: string; label: string }[];
    today: { id: number; name: string; tooth: number | null }[];
    history: HistoryRow[];
    booking: Booking;
    specialty: SpecialtyData;
    periodontal: Periodontal;
    orders: VisitOrders;
    alerts: { kind: 'allergy' | 'alert' | 'condition'; label: string; severity?: string | null }[];
    medical: { record: MedicalRecord; editor: MedicalEditor; print_send_url: string | null };
    suggestions: Record<string, { diagnosis: string; services: string[] }>;
    rx: {
      can_prescribe: boolean;
      templates: RxTemplate[];
      /** What the doctor chooses between for "when to take it" (before or after food, ...). */
      timings: Record<string, string>;
      prescriber: { name: string; registration: string | null } | null;
      on: string;
      previous: RxPrevious[];
      allergy: { status: 'documented' | 'none_known' | 'not_recorded'; allergies: { label: string; severity: string | null; reaction: string | null }[]; fingerprint: string };
      issued: { number: string | null; print_url: string } | null;
    };
    finished: boolean;
    to_bill: number;
    /** What happens by itself (`VisitAutomation`). */
    automation: Automation;
  };
  care:Parameters<typeof CarePanel>[0]['care'] | null;
  can_edit: boolean;
  /** Filing an X-ray or a photo against a tooth; null where the user may not file documents. */
  attach: Attach | null;
  /** What was typed here and not yet signed, kept on the server (`workspace_draft`). */
  draft?: Record<string, unknown> | null;
  /** Who the browser's copy of the draft belongs to, and the key that seals it (`draftVault`). */
  draft_vault: { owner: string; key: string | null };
  /** Set when the desk runs this visit for a dentist who has no login. */
  desk: { dentist: string } | null;
  links: { finish: string; draft: string; summary: string; record: string | null; patient: string; calendar: string; today: string; checkout: string | null; tooth: string | null };
};

/** One line of the visit's work: an item of an open plan (`id`), or a new one from the clinic's services. */
type Work = {
  key: string; id: number | null; procedure_id: number | null; label: string; tooth: number | null; surfaces: string[]; price: number | null; visits: number; step: number; done: boolean;
  /** Visits already done, the stages' names, what was written last time, and today's note. */
  sittingsDone: number; stages: string[]; lastNote: string | null; lastDate: string | null; note: string;
  /** What the doctor decided about it, kept with the plan. */
  priority: string; duration: string; remarks: string; diagnosis: string;
  /** This sitting's own record: materials, the tooth's condition after it, the work left and what the patient is told. */
  materials: string; sittingCondition: string; nextPlan: string; nextInstructions: string;
  /** What the last sitting left for this one, and whether every sitting is already done. */
  lastMaterials: string | null; lastPlan: string | null; lastInstructions: string | null; allDone: boolean;
  /** The condition the tooth is left in when the treatment is signed off, as is usual for it. */
  finalCondition: string | null;
  /** The sign-off, when the doctor completes the treatment with this (last) sitting. */
  complete: SignOff | null;
};

/** One step's part of the visit screen. It stays mounted when hidden, so nothing typed is lost between steps. */
function Step({ on, children }: { on: boolean; children: React.ReactNode }) {
  return <div className={on ? 'flex flex-col gap-3' : 'hidden'}>{children}</div>;
}

/** The sitting fields of a new line: nothing yet, nothing left by an earlier sitting. */
const NEW_SITTING = { materials: '', sittingCondition: '', nextPlan: '', nextInstructions: '', lastMaterials: null, lastPlan: null, lastInstructions: null, allDone: false, finalCondition: null, complete: null } as const;

const stageOf = (w: Work) => w.stages[w.sittingsDone] ?? `Sitting ${w.sittingsDone + 1}`;
const isLastSitting = (w: Work) => w.sittingsDone + 1 >= w.visits;
/** What today's visit of a treatment adds to the bill: its share of the price, the last visit taking the remainder (as the server does). */
const amountToday = (w: Work) => {
  if (w.price === null) {
    return 0;
  }
  if (w.visits <= 1) {
    return w.price;
  }
  const share = Math.round((w.price / w.visits) * 100) / 100;

  return isLastSitting(w) ? Math.round((w.price - share * (w.visits - 1)) * 100) / 100 : share;
};
/** The phrases offered for a sitting's note follow the treatment, so a crown is not offered "Canals located". */
const COMMON_NOTES = ['Pain settled', 'Patient comfortable'];
const quickNotesFor = (label: string): string[] => {
  const name = label.toLowerCase();
  if (/root canal|rct|endodont|pulpectomy/.test(name)) return ['Canals located', 'Cleaning done', 'Dressing placed', 'Obturation done', ...COMMON_NOTES];
  if (/crown|bridge|veneer|zirconia|ceramic cap/.test(name)) return ['Tooth prepared', 'Impression taken', 'Temporary placed', 'Crown fitted', 'Cemented', ...COMMON_NOTES];
  if (/implant/.test(name)) return ['Implant placed', 'Healing checked', 'Abutment placed', 'Crown fitted', ...COMMON_NOTES];
  if (/denture/.test(name)) return ['Impression taken', 'Try-in done', 'Denture delivered', ...COMMON_NOTES];
  if (/wisdom|surg|flap|gum/.test(name)) return ['Surgery done', 'Sutures placed', 'Sutures removed', ...COMMON_NOTES];

  return ['Treatment done', 'Dressing placed', ...COMMON_NOTES];
};

const rupee = (n: number) => `₹${Math.round(n).toLocaleString('en-IN')}`;
const initials = (name: string) => name.split(' ').filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('');
const time12 = (time: string) => {
  const [h, m] = time.split(':').map(Number);

  return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};
const dayLabel = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
const BLANK_LINE: RxLine = { drug_name: '', dosage: '', frequency: '', duration: '', instructions: null };

export default function DentalConsultation(props: Props) {
  return (
    <ClinicPortalShell title={`${props.patient.name} · Dental`}>
      <DentalPage {...props} />
    </ClinicPortalShell>
  );
}

type Tab = 'today' | 'specialty' | 'history' | 'treatments' | 'orders';
type SpecialtyPart = 'endo' | 'implant' | 'ortho' | 'lab' | 'gums';

/**
 * The dental workspace as one screen: why the patient came, what is found on which tooth (and what is usually done about
 * it, one tap away), the work done today, the diagnosis it adds up to, the prescription and the next visit. One bar at
 * the bottom signs the visit; nothing needs scrolling to find the way out.
 */
function DentalPage({ encounter, patient, visit, dental, care, can_edit: canEdit, attach, draft: serverDraft, draft_vault: vault, desk, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const readOnly = !canEdit || dental.finished;
  const [tab, setTab] = useState<Tab>('today');
  const [part, setPart] = useState<SpecialtyPart>('endo');
  // One tooth panel is mounted at a time, so it is placed by the screen's width and not hidden by CSS.
  const [wide, setWide] = useState(() => window.matchMedia('(min-width: 1280px)').matches);
  useEffect(() => {
    const query = window.matchMedia('(min-width: 1280px)');
    const follow = () => setWide(query.matches);
    query.addEventListener('change', follow);

    return () => query.removeEventListener('change', follow);
  }, []);
  const [busy, setBusy] = useState(false);

  const [complaintKeys, setComplaintKeys] = useState<string[]>([]);
  const [complaintText, setComplaintText] = useState(dental.consultation.complaint ?? visit?.reason ?? '');
  const [findingsText, setFindingsText] = useState(dental.consultation.findings ?? '');
  const [examRows, setExamRows] = useState<ExamRow[]>(dental.examination.saved);
  /** The diagnoses; until the doctor changes them, what the findings usually mean stands in (`dxRows`). */
  const [dx, setDx] = useState<Dx[]>(() => dental.diagnosis.saved.map((d) => ({ description: d.description, status: d.status, teeth: d.teeth, severity: d.severity ?? '', priority: d.priority ?? '', procedure_id: d.procedure_id, notes: d.notes ?? '' })));
  const [dxTouched, setDxTouched] = useState(dental.diagnosis.saved.length > 0);
  const [advice, setAdvice] = useState(dental.consultation.advice ?? '');
  const [showExam, setShowExam] = useState(Boolean(dental.consultation.findings));

  const charted = useMemo(() => new Map(dental.teeth.map((t) => [t.tooth, t])), [dental.teeth]);
  /** Findings made on this visit: tooth → condition (the chart as saved is `charted`). */
  const [findings, setFindings] = useState<Record<number, { condition: string; surfaces: string[]; note: string }>>({});
  const [selected, setSelected] = useState<number | null>(null);
  const [dentition, setDentition] = useState<Dentition>(() => dentitionFor(patient.age, dental.teeth.filter((t) => t.status !== 'sound').map((t) => t.tooth)));
  const stateOf = (tooth: number) => findings[tooth]?.condition ?? charted.get(tooth)?.status ?? 'sound';

  /** A treatment already begun is what the patient came back for, so today's visit of it starts ticked. */
  const continuingIds = useMemo(() => new Set(dental.continuing.map((c) => c.id)), [dental.continuing]);
  const [work, setWork] = useState<Work[]>(() =>
    dental.plans.flatMap((plan) => plan.items.map((item) => ({
      key: `i${item.id}`, id: item.id, procedure_id: null, label: item.description, tooth: item.tooth, surfaces: item.surfaces, price: item.price,
      visits: item.sittings_total ?? item.visits, step: item.step, done: continuingIds.has(item.id) && !dental.finished && !item.all_done,
      sittingsDone: item.sittings_done, stages: item.stages.map((s) => s.name), lastNote: item.last_note, lastDate: item.last_date, note: '',
      priority: item.priority ?? '', duration: item.duration ?? '', remarks: item.remarks ?? '', diagnosis: item.diagnosis ?? '',
      ...NEW_SITTING, lastMaterials: item.last_materials, lastPlan: item.last_plan, lastInstructions: item.last_instructions, allDone: item.all_done, finalCondition: item.final_condition,
    }))),
  );
  const patchWork = (key: string, patch: Partial<Work>) => setWork((all) => all.map((x) => (x.key === key ? { ...x, ...patch } : x)));
  const [detailsOpen, setDetailsOpen] = useState<Set<string>>(() => new Set());
  const [accepting, setAccepting] = useState<Plan | null>(null);
  /** A treatment whose sittings are all done, being signed off from its own card. */
  const [completing, setCompleting] = useState<Props['dental']['continuing'][number] | null>(null);
  /** The plan item as the server last sent it: where it stands (started, and the link to start it). */
  const itemOf = (id: number) => dental.plans.flatMap((plan) => plan.items).find((item) => item.id === id);
  const startOf = (id: number) => itemOf(id)?.start_url ?? null;
  /** A step on the plan itself (show it, accept it, start a treatment): the visit's unsaved work stays as it is. */
  const postTo = (url: string, body: Record<string, unknown> = {}) => router.post(url, body as never, { preserveScroll: true, preserveState: true, onSuccess: () => { setAccepting(null); setCompleting(null); } });
  const [serviceQuery, setServiceQuery] = useState('');
  const total = work.filter((w) => w.done).reduce((n, w) => n + amountToday(w), 0);

  const [rxLines, setRxLines] = useState<RxLine[]>([]);
  const [allergyChecked, setAllergyChecked] = useState(false);
  /** The earlier prescription these medicines were repeated from, and the one waiting for the doctor's confirmation. */
  const [repeatedFrom, setRepeatedFrom] = useState<{ id: number; number: string | null } | null>(null);
  const [repeating, setRepeating] = useState<RxPrevious | null>(null);
  const allergyDocumented = dental.rx.allergy.status === 'documented';

  const firstDay = dental.booking.days.find((d) => d.times.length > 0) ?? null;
  const [book, setBook] = useState(false);
  const [booking, setBooking] = useState<{ date: string; time: string; step: number; count: number }>({ date: firstDay?.date ?? '', time: firstDay?.times[0] ?? '', step: 7, count: 1 });
  /** A treatment that is planned and needs several sittings: its visits are offered (and switched on) as booked, as the doctor plans it. */
  const sittings = useMemo(() => {
    // Visits still to book: those to come after today (today's own, if it is being done, is not booked again), less the ones already in the diary.
    const left = (w: Work) => w.visits - w.sittingsDone - (w.done ? 1 : 0) - dental.booking.upcoming.length;
    const multi = work.filter((w) => w.visits > 1 && left(w) > 0);

    return multi.length === 0 ? null : { count: Math.min(12, Math.max(...multi.map(left))), step: Math.min(...multi.map((w) => w.step)), names: multi.map((w) => w.label) };
  }, [work]);
  /** One tap for "the next sitting in a few days": the first free day from then on, at the time already chosen where that day has it. */
  const pickIn = (days: number) => {
    const from = new Date();
    from.setDate(from.getDate() + days);
    const wanted = from.toISOString().slice(0, 10);
    const day = dental.booking.days.find((d) => d.date >= wanted && d.times.length > 0) ?? firstDay;
    if (!day) {
      return;
    }
    setTouched(true);
    setBook(true);
    setBooking((b) => ({ ...b, date: day.date, time: day.times.includes(b.time) ? b.time : day.times[0], step: days >= 14 ? 14 : b.step }));
  };
  const [touched, setTouched] = useState(false);
  useEffect(() => {
    if (touched || readOnly) {
      return;
    }
    if (sittings && firstDay) {
      setBook(true);
      setBooking((b) => ({ ...b, count: sittings.count, step: sittings.step }));
    } else {
      setBook(false);
    }
  }, [sittings, touched, readOnly]); // eslint-disable-line react-hooks/exhaustive-deps
  const times = dental.booking.days.find((d) => d.date === booking.date)?.times ?? [];

  const complaintInput = useRef<HTMLInputElement>(null);
  /** Chips add their words to the complaint and take them out again; whatever the doctor typed stays. "Other" adds no words, it asks for them. */
  const toggleComplaint = (key: string) => {
    const keys = complaintKeys.includes(key) ? complaintKeys.filter((k) => k !== key) : [...complaintKeys, key];
    const labelOf = (k: string) => (k === 'other' ? null : dental.complaints.find((c) => c.key === k)?.label ?? null);
    const chipWords = new Set(dental.complaints.filter((c) => c.key !== 'other').map((c) => c.label));
    const typed = complaintText.split(',').map((part) => part.trim()).filter((part) => part !== '' && !chipWords.has(part));
    setComplaintKeys(keys);
    setComplaintText([...keys.map(labelOf).filter(Boolean), ...typed].join(', '));
    if (key === 'other' && !complaintKeys.includes('other')) {
      window.setTimeout(() => complaintInput.current?.focus(), 0);
    }
  };

  const setCondition = (tooth: number, condition: string) => {
    const surfaces = dental.conditions[condition]?.surface ? findings[tooth]?.surfaces ?? charted.get(tooth)?.surfaces ?? [] : [];
    setFindings((f) => ({ ...f, [tooth]: { condition, surfaces, note: f[tooth]?.note ?? '' } }));
  };
  const toggleSurface = (tooth: number, surface: string) => {
    const current = findings[tooth] ?? { condition: stateOf(tooth), surfaces: charted.get(tooth)?.surfaces ?? [], note: '' };
    const surfaces = current.surfaces.includes(surface) ? current.surfaces.filter((s) => s !== surface) : [...current.surfaces, surface];
    setFindings((f) => ({ ...f, [tooth]: { ...current, surfaces } }));
  };
  const setToothNote = (tooth: number, note: string) => {
    const current = findings[tooth] ?? { condition: stateOf(tooth), surfaces: charted.get(tooth)?.surfaces ?? [], note: '' };
    setFindings((f) => ({ ...f, [tooth]: { ...current, note } }));
  };
  /** Added at the chair, so it counts as done today; untick it to leave it on the plan only. */
  const addService = (service: Service, tooth: number | null) => {
    const surfaces = tooth ? findings[tooth]?.surfaces ?? [] : [];
    setWork((w) => [...w, { key: `n${Date.now()}${w.length}`, id: null, procedure_id: service.id, label: service.name, tooth, surfaces, price: service.price, visits: service.visits, step: service.step, done: true, sittingsDone: 0, stages: service.stages, lastNote: null, lastDate: null, note: '', priority: '', duration: '', remarks: '', diagnosis: tooth ? dxFilled.find((row) => row.teeth.includes(tooth))?.description.trim() ?? '' : '', ...NEW_SITTING }]);
    setServiceQuery('');
  };
  const matches = serviceQuery.trim().length > 0 ? dental.services.filter((s) => `${s.name} ${s.code ?? ''}`.toLowerCase().includes(serviceQuery.trim().toLowerCase())).slice(0, 6) : [];

  /** The clinic's own services that usually follow a finding (`config/clinic_dental.php` suggestions), in the order they are usually chosen. */
  const suggestionsFor = (condition: string): Service[] => {
    const needles = dental.suggestions[condition]?.services ?? [];
    const seen = new Set<number>();

    return needles.flatMap((needle) => dental.services.filter((s) => s.name.toLowerCase().includes(needle))).filter((s) => (seen.has(s.id) ? false : (seen.add(s.id), true))).slice(0, 4);
  };

  const changed = Object.entries(findings).filter(([tooth, f]) => f.condition !== (charted.get(Number(tooth))?.status ?? 'sound') || JSON.stringify(f.surfaces) !== JSON.stringify(charted.get(Number(tooth))?.surfaces ?? []) || f.note.trim() !== '');
  /** What this visit's findings add up to (a diagnosis, and the teeth it was found on), so the doctor confirms a diagnosis instead of typing one. */
  const suggestions = (() => {
    const byName = new Map<string, number[]>();
    for (const [tooth, f] of changed) {
      const name = dental.suggestions[f.condition]?.diagnosis;
      if (name) {
        byName.set(name, [...(byName.get(name) ?? []), Number(tooth)]);
      }
    }

    return [...byName].map(([description, teeth]) => ({ description, teeth: teeth.sort((a, b) => a - b) }));
  })();
  const dxRows: Dx[] = dxTouched ? dx : suggestions.map((suggestion) => ({ ...BLANK_DX, description: suggestion.description, teeth: suggestion.teeth }));
  const setDxRows = (rows: Dx[]) => {
    setDxTouched(true);
    setDx(rows);
  };
  const dxFilled = dxRows.filter((row) => row.description.trim() !== '');

  /** Treatment still to do on a tooth: something planned and not done today, a diagnosis with a proposed procedure, or a finding that needs care. */
  const needsTreatment = (tooth: number) => {
    const here = work.filter((w) => w.tooth === tooth);
    if (here.some((w) => !w.done)) {
      return true;
    }
    if (here.length > 0) {
      return false;
    }
    const category = dental.conditions[stateOf(tooth)]?.category;

    return dxRows.some((row) => row.procedure_id !== null && row.teeth.includes(tooth)) || category === 'pathology' || category === 'urgent';
  };
  const changedTeeth = new Set(changed.map(([tooth]) => Number(tooth)));
  const lookOf = (tooth: number): ToothLook => {
    const state = stateOf(tooth);
    const surfaces = findings[tooth]?.surfaces ?? charted.get(tooth)?.surfaces ?? [];

    return { ...lookOfCondition(state, dental.conditions[state], surfaces), required: needsTreatment(tooth), done: work.some((w) => w.tooth === tooth && w.done), fresh: changedTeeth.has(tooth) };
  };
  const chartedCounts: Record<Dentition, number> = { adult: 0, child: 0 };
  for (const tooth of new Set([...charted.keys(), ...Object.keys(findings).map(Number)])) {
    if (stateOf(tooth) !== 'sound') {
      chartedCounts[isChildTooth(tooth) ? 'child' : 'adult'] += 1;
    }
  }
  const conditionsOnChart = [...new Set([...charted.keys(), ...Object.keys(findings).map(Number)].map(stateOf))].filter((key) => key !== 'sound' && dental.conditions[key]);
  /** Adds a diagnosis for a tooth: the usual name for what was found, with the tooth on it (added to the diagnosis of that name when there is one). */
  const diagnoseTooth = (tooth: number) => {
    const state = stateOf(tooth);
    const name = dental.suggestions[state]?.diagnosis ?? '';
    const same = name === '' ? -1 : dxRows.findIndex((row) => row.description.trim().toLowerCase() === name.toLowerCase());
    if (same >= 0) {
      setDxRows(dxRows.map((row, index) => (index === same && !row.teeth.includes(tooth) ? { ...row, teeth: [...row.teeth, tooth].sort((a, b) => a - b) } : row)));
    } else {
      setDxRows([...dxRows.filter((row) => row.description.trim() !== '' || row.teeth.length > 0), { ...BLANK_DX, description: name, teeth: [tooth] }]);
    }
  };
  const doneCount = work.filter((w) => w.done).length;
  const finishLabel = busy ? 'Saving…' : doneCount === 0 ? 'Finish consultation' : `Finish visit · ${rupee(total)}`;
  const rxFilled = rxLines.filter((l) => l.drug_name.trim() !== '');
  const blockedByAllergy = rxFilled.length > 0 && allergyDocumented && !allergyChecked;
  /** A sign-off started on the last sitting cannot be left half written: finish it, or untick it. */
  const blockedBySignOff = work.some((w) => w.done && w.complete !== null && !signOffReady(w.complete));

  const repeatPrescription = (source: RxPrevious) => {
    setRxLines((lines) => [...lines, ...source.items.filter((line) => !lines.some((l) => l.drug_name === line.drug_name)).map((line) => ({ ...line }))]);
    setRepeatedFrom({ id: source.id, number: source.number });
    setRepeating(null);
  };
  const addTemplate = (template: RxTemplate) =>
    setRxLines((lines) => [...lines, ...template.lines.filter((line) => !lines.some((l) => l.drug_name === line.drug_name))]);

  const finish = () => {
    if (readOnly || busy || blockedByAllergy || blockedBySignOff) {
      return;
    }
    router.post(
      links.finish,
      {
        consultation: { complaint: complaintText || null, findings: findingsText || null, diagnosis: dxFilled.map((row) => row.description.trim()).join(', ').slice(0, 255) || null, advice: advice || null },
        examination: examRows,
        diagnoses: dxFilled.map((row) => ({ description: row.description.trim(), status: row.status, teeth: row.teeth, severity: row.severity || undefined, priority: row.priority || undefined, procedure_id: row.procedure_id ?? undefined, notes: row.notes.trim() || undefined })),
        findings: changed.map(([tooth, f]) => ({ tooth: Number(tooth), condition: f.condition, surfaces: f.surfaces, note: f.note.trim() || undefined })),
        work: work.map((w) => ({ id: w.id ?? undefined, procedure_id: w.procedure_id ?? undefined, tooth: w.tooth ?? undefined, surfaces: w.surfaces, done: w.done, visits: w.visits > 1 ? w.visits : undefined, sitting_note: w.visits > 1 && w.note.trim() ? w.note.trim() : undefined,
          materials: w.visits > 1 && w.done ? w.materials.trim() || undefined : undefined, next_plan: w.visits > 1 && w.done ? w.nextPlan.trim() || undefined : undefined,
          next_instructions: w.visits > 1 && w.done ? w.nextInstructions.trim() || undefined : undefined, condition: w.visits > 1 && w.done && w.sittingCondition ? w.sittingCondition : undefined,
          complete: w.visits > 1 && w.done && w.complete && isLastSitting(w) ? signOffBody(w.complete) : undefined, priority: w.priority || null, duration: w.duration.trim() || null, remarks: w.remarks.trim() || null, diagnosis: w.diagnosis || null })),
        booking: book && booking.date && booking.time ? booking : null,
        prescription: rxFilled.length > 0 ? { items: rxFilled.map((l) => ({ ...l, instructions: l.instructions || null })), repeated_from: repeatedFrom?.id, allergy_fingerprint: allergyDocumented ? dental.rx.allergy.fingerprint : undefined } : undefined,
      } as never,
      {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        // A signed visit opens on what was done for the doctor, at the top.
        onSuccess: (page) => {
          if ((page.props as unknown as Props).dental?.finished) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
          }
        },
      },
    );
  };

  /* The visit step by step: one part on the screen at a time, or all of it for whoever prefers one page. */
  const stepKeys = VISIT_STEPS.map((s) => s.key).filter((key) => key !== 'medicines' || dental.rx.can_prescribe);
  const [step, setStep] = useState<StepKey>(() => {
    const url = new URL(window.location.href);
    let asked: string | null = null;
    try {
      asked = window.sessionStorage.getItem(PART_KEY);
    } catch {
      // Storage can be blocked; the visit starts at the first step.
    }
    const wanted = url.searchParams.has('repeat') ? 'medicines' : stepFor(asked ?? url.hash.slice(1));

    return wanted && stepKeys.includes(wanted) ? wanted : 'complaint';
  });
  const [allAtOnce, setAllAtOnce] = useState(() => {
    try {
      return window.localStorage.getItem('oralcares:visit-all') === '1';
    } catch {
      return false;
    }
  });
  useEffect(() => {
    try {
      window.sessionStorage.removeItem(PART_KEY);
    } catch {
      // Nothing to remove.
    }
  }, []);
  const guided = !readOnly && !allAtOnce;
  const shows = (key: StepKey) => !guided || step === key;
  const railRef = useRef<HTMLDivElement>(null);
  const goTo = (key: StepKey) => {
    setStep(key);
    window.requestAnimationFrame(() => railRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
  };
  const toggleView = () => {
    setAllAtOnce(!allAtOnce);
    try {
      window.localStorage.setItem('oralcares:visit-all', allAtOnce ? '0' : '1');
    } catch {
      // The choice then lasts for this screen only.
    }
  };
  const previousStep = stepKeys[stepKeys.indexOf(step) - 1];
  const nextStep = stepKeys[stepKeys.indexOf(step) + 1];
  const labelOfStep = (key: StepKey) => VISIT_STEPS.find((s) => s.key === key)!.label;
  const counted = (count: number, one: string, many: string) => (count > 0 ? `${count} ${count === 1 ? one : many}` : null);
  /** What has been entered in each step, shown under its name. */
  const filled: Partial<Record<StepKey, string | null>> = {
    complaint: complaintText.trim() || null,
    checkup: examRows.length + changed.length > 0 ? String(examRows.length + changed.length) : null,
    diagnosis: dxFilled.length > 0 ? String(dxFilled.length) : null,
    treatment: doneCount > 0 ? `${doneCount} done · ${rupee(total)}` : null,
    medicines: counted(rxFilled.length, 'medicine', 'medicines'),
    finish: book && booking.date ? `Next ${dayLabel(booking.date)}` : null,
  };
  // Ctrl+Enter signs the visit from anywhere on the screen.
  const finishRef = useRef(finish);
  finishRef.current = finish;
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
        event.preventDefault();
        finishRef.current();
      }
    };
    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, []);

  /**
   * What the doctor has typed or ticked is kept in this browser while the visit is open, so a refresh, a closed tab or a
   * dropped connection does not lose it. It is removed once the visit is signed, and the doctor can discard it.
   */
  const draftKey = `dental-draft:${vault.owner}:${encounter.id}`;
  /** Set while this browser holds something the server has not taken; its copy is then the newer one. */
  const unsentKey = `${draftKey}:unsent`;
  /** Where the copy was kept before it was sealed: read once by whoever works the visit, then removed. */
  const legacyKey = `dental-draft:${encounter.id}`;
  const forgetLocal = (...keys: string[]) => keys.forEach((key) => window.localStorage.removeItem(key));
  const [confirmDiscard, setConfirmDiscard] = useState(false);
  const snapshot = { book, booking, touched, complaintKeys, complaintText, findingsText, examRows, dx, dxTouched, advice, findings, rxLines, allergyChecked, repeatedFrom, work: work.map((w) => ({ key: w.key, id: w.id, procedure_id: w.procedure_id, label: w.label, tooth: w.tooth, surfaces: w.surfaces, price: w.price, visits: w.visits, step: w.step, done: w.done, note: w.note, stages: w.stages, priority: w.priority, duration: w.duration, remarks: w.remarks, diagnosis: w.diagnosis, materials: w.materials, sittingCondition: w.sittingCondition, nextPlan: w.nextPlan, nextInstructions: w.nextInstructions, complete: w.complete })) };
  const pristine = useRef<string | null>(null);
  pristine.current ??= JSON.stringify(snapshot);
  const hydrated = useRef(false);
  const [draftRestored, setDraftRestored] = useState(false);
  /** Settles once any kept draft is back on screen, so what is added on top of it is not overwritten. */
  const restored = useRef<Promise<void>>(Promise.resolve());
  useEffect(() => {
    const restore = async () => {
    try {
      if (readOnly) {
        forgetLocal(draftKey, unsentKey, legacyKey, `${legacyKey}:unsent`);
      } else {
        // The server's copy comes first (it follows the visit to any screen), except where this browser still holds work that never reached it.
        const sealed = window.localStorage.getItem(draftKey);
        const local = sealed ? await openDraft(vault.key, sealed) : window.localStorage.getItem(legacyKey);
        const unsent = window.localStorage.getItem(sealed ? unsentKey : `${legacyKey}:unsent`);
        const raw = unsent && local ? local : serverDraft ? JSON.stringify(serverDraft) : local;
        if (raw) {
          const d = JSON.parse(raw) as typeof snapshot;
          setComplaintKeys(d.complaintKeys ?? []);
          setComplaintText(d.complaintText ?? '');
          setFindingsText(d.findingsText ?? '');
          setExamRows((d.examRows ?? []).filter((row) => row.part && row.finding));
          // A draft kept before diagnoses had their own details held one line of text.
          const older = d as typeof d & { diagnosisText?: string; diagnosisTouched?: boolean };
          if (d.dx) {
            // The server keeps an empty text as null, so every text comes back as text.
            setDx(d.dx.map((row) => ({ description: row.description ?? '', status: row.status ?? 'confirmed', teeth: row.teeth ?? [], severity: row.severity ?? '', priority: row.priority ?? '', procedure_id: row.procedure_id ?? null, notes: row.notes ?? '' })));
            setDxTouched(Boolean(d.dxTouched));
          } else if (older.diagnosisTouched && older.diagnosisText) {
            setDx([{ ...BLANK_DX, description: older.diagnosisText }]);
            setDxTouched(true);
          }
          setAdvice(d.advice ?? '');
          setShowExam(Boolean(d.findingsText) || showExam);
          setFindings(Object.fromEntries(Object.entries(d.findings ?? {}).map(([tooth, f]) => [tooth, { condition: f.condition, surfaces: f.surfaces ?? [], note: f.note ?? '' }])));
          setRxLines((d.rxLines ?? []).map((line) => ({ ...line, drug_name: line.drug_name ?? '', dosage: line.dosage ?? '', frequency: line.frequency ?? '', duration: line.duration ?? '' })));
          setAllergyChecked(Boolean(d.allergyChecked));
          setRepeatedFrom(d.repeatedFrom ?? null);
          // The next visit the doctor chose, kept only while that day is still offered.
          if (d.touched && (d.booking?.date === '' || dental.booking.days.some((day) => day.date === d.booking?.date && day.times.length > 0))) {
            setTouched(true);
            setBook(Boolean(d.book));
            setBooking(d.booking);
          }
          setWork((current) => {
            const saved = new Map((d.work ?? []).map((w) => [w.key, w]));
            const kept = current.map((w) => (saved.has(w.key) ? { ...w, done: saved.get(w.key)!.done, note: saved.get(w.key)!.note ?? '', visits: saved.get(w.key)!.visits, priority: saved.get(w.key)!.priority ?? w.priority, duration: saved.get(w.key)!.duration ?? w.duration, remarks: saved.get(w.key)!.remarks ?? w.remarks, diagnosis: saved.get(w.key)!.diagnosis ?? w.diagnosis, materials: saved.get(w.key)!.materials ?? '', sittingCondition: saved.get(w.key)!.sittingCondition ?? '', nextPlan: saved.get(w.key)!.nextPlan ?? '', nextInstructions: saved.get(w.key)!.nextInstructions ?? '', complete: cleanSignOff(saved.get(w.key)!.complete) } : w));
            const added = (d.work ?? []).filter((w) => w.key.startsWith('n') && !current.some((c) => c.key === w.key)).map((w) => ({ ...w, sittingsDone: 0, lastNote: null, lastDate: null, priority: w.priority ?? '', duration: w.duration ?? '', remarks: w.remarks ?? '', diagnosis: w.diagnosis ?? '', ...NEW_SITTING, materials: w.materials ?? '', sittingCondition: w.sittingCondition ?? '', nextPlan: w.nextPlan ?? '', nextInstructions: w.nextInstructions ?? '', complete: cleanSignOff(w.complete) }));

            return [...kept, ...added] as Work[];
          });
          setDraftRestored(true);
        }
      }
    } catch {
      // Storage can be blocked or hold an old shape; the visit simply starts clean.
    }
    hydrated.current = true;
    };
    restored.current = restore();
  }, []); // eslint-disable-line react-hooks/exhaustive-deps
  // "Repeat" on Patient 360 opens the visit with `?repeat=`: the medicines are copied in (after any saved draft) and nothing
  // is prescribed until the doctor signs. The parameter is dropped at once, so a refresh does not copy them again.
  useEffect(() => {
    const url = new URL(window.location.href);
    const wanted = Number(url.searchParams.get('repeat'));
    if (!wanted) {
      return;
    }
    url.searchParams.delete('repeat');
    window.history.replaceState(window.history.state, '', url);
    const source = dental.rx.previous.find((rx) => rx.id === wanted && rx.repeatable);
    if (source && !readOnly) {
      void restored.current.then(() => {
        repeatPrescription(source);
        window.requestAnimationFrame(() => document.getElementById('prescriptions')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
      });
    }
  }, []); // eslint-disable-line react-hooks/exhaustive-deps
  const serialised = JSON.stringify(snapshot);
  const [save, setSave] = useState<SaveState>(null);
  /** Only the latest change may say how saving went. */
  const saveTurn = useRef(0);
  const keptHere = useRef(true);
  useEffect(() => {
    if (!hydrated.current || readOnly) {
      return;
    }
    const turn = ++saveTurn.current;
    const untouched = serialised === pristine.current;
    if (!untouched) {
      setSave('saving');
    }
    const settle = (taken: boolean) => {
      if (turn === saveTurn.current) {
        if (taken) {
          try {
            forgetLocal(unsentKey, `${legacyKey}:unsent`);
          } catch {
            // Nothing to remove.
          }
        }
        setSave(untouched ? null : taken ? 'saved' : keptHere.current ? 'local' : 'unsaved');
      }
    };
    const timer = window.setTimeout(async () => {
      try {
        if (serialised === pristine.current) {
          forgetLocal(draftKey, unsentKey, legacyKey, `${legacyKey}:unsent`);
        } else {
          // Never kept in the clear: where the browser cannot seal it, only the server's copy is kept.
          const sealed = await sealDraft(vault.key, serialised);
          if (turn !== saveTurn.current) {
            return;
          }
          if (sealed === null) {
            keptHere.current = false;

            return;
          }
          window.localStorage.setItem(draftKey, sealed);
          window.localStorage.setItem(unsentKey, '1');
          forgetLocal(legacyKey, `${legacyKey}:unsent`);
        }
        keptHere.current = true;
      } catch {
        keptHere.current = false;
        // Not saving the draft must never get in the way of the visit.
      }
    }, 600);
    const serverTimer = window.setTimeout(() => {
      const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
      fetch(links.draft, {
        method: 'PUT',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
        body: JSON.stringify({ draft: untouched ? null : JSON.parse(serialised) }),
      })
        .then((response) => settle(response.ok))
        // The copy in this browser still holds; the next change tries the server again.
        .catch(() => settle(false));
    }, 2000);

    return () => {
      window.clearTimeout(timer);
      window.clearTimeout(serverTimer);
    };
  }, [serialised, readOnly, draftKey, unsentKey, links.draft]);
  const discardDraft = () => {
    try {
      forgetLocal(draftKey, unsentKey, legacyKey, `${legacyKey}:unsent`);
    } catch {
      // Nothing to remove.
    }
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    fetch(links.draft, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
      body: JSON.stringify({ draft: null }),
    })
      .catch(() => undefined)
      .finally(() => window.location.reload());
  };

  const ageSex = [patient.age !== null ? `${patient.age} y` : null, patient.gender ? patient.gender[0].toUpperCase() + patient.gender.slice(1) : null].filter(Boolean).join(' · ');
  const next = dental.booking.upcoming[0] ?? null;
  const [editingHistory, setEditingHistory] = useState(false);
  const [sharing, setSharing] = useState(false);
  const medicines = dental.medical.record.medications;
  const allergies = dental.alerts.filter((a) => a.kind === 'allergy');
  const precautions = dental.alerts.filter((a) => a.kind === 'alert');
  const conditions = dental.alerts.filter((a) => a.kind === 'condition');

  /* Every part of the visit, one tap away: its steps, the specialty records and what came before. */
  const STEP_ICON: Record<StepKey, LucideIcon> = { complaint: MessageSquareText, checkup: Smile, diagnosis: ClipboardList, treatment: Wrench, medicines: Pill, finish: CalendarCheck2 };
  const groups: NavGroup[] = [
    { label: 'This visit', items: stepKeys.map((key) => ({ key, label: labelOfStep(key), icon: STEP_ICON[key], note: key === 'complaint' || key === 'finish' ? null : filled[key]?.match(/\d+/)?.[0] ?? null })) },
    {
      label: 'Specialty',
      items: [
        { key: 'sp:endo', label: 'Root canal', icon: Stethoscope, note: dental.specialty.endodontic.length ? String(dental.specialty.endodontic.length) : null },
        { key: 'sp:implant', label: 'Implants', icon: Wrench, note: dental.specialty.implants.length ? String(dental.specialty.implants.length) : null },
        { key: 'sp:ortho', label: 'Braces', icon: Smile, note: dental.specialty.ortho.case ? '1' : null },
        { key: 'sp:gums', label: 'Gums', icon: ShieldAlert, note: null },
        { key: 'sp:lab', label: 'Lab', icon: ClipboardList, note: dental.specialty.lab.length ? String(dental.specialty.lab.length) : null },
      ],
    },
    {
      label: 'Records',
      items: [
        { key: 'treatments', label: 'Treatments and packages', icon: Wallet },
        { key: 'history', label: 'Earlier visits', icon: History },
        { key: 'orders', label: 'Orders and reports', icon: FlaskConical, note: dental.orders.items.some((o) => o.status === 'resulted') ? 'New' : null },
        ...(links.record ? [{ key: 'record', label: 'Full record', icon: FileText }] : []),
      ],
    },
  ];
  const current = tab === 'today' ? step : tab === 'specialty' ? `sp:${part}` : tab;
  const open = (key: string) => {
    if (key === 'record') {
      router.visit(links.record!);
    } else if (key.startsWith('sp:')) {
      setTab('specialty');
      setPart(key.slice(3) as SpecialtyPart);
    } else if (key === 'history' || key === 'treatments' || key === 'orders') {
      setTab(key);
    } else {
      setTab('today');
      // On one page every part is already there: go to it.
      setStep(key as StepKey);
      window.setTimeout(() => document.getElementById(`visit-${key}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 60);
    }
  };
  const warning = [...allergies.map((a) => `Allergy: ${a.label}`), ...precautions.map((a) => a.label), ...conditions.map((a) => a.label)].join(', ') || null;
  // On a wide screen the teeth step keeps the tooth beside the chart; every other part has the visit's summary there.
  const onTeeth = wide && tab === 'today' && step === 'checkup' && !dental.finished;

  const toothPanel =
    selected === null ? (
      <p className="text-[13px] text-cx-text-2">Tap a tooth on the chart to record what you find.</p>
    ) : (
      <ToothPanel
        key={selected}
        tooth={selected}
        state={stateOf(selected)}
        surfaces={findings[selected]?.surfaces ?? charted.get(selected)?.surfaces ?? []}
        note={findings[selected]?.note ?? ''}
        saved={charted.get(selected)}
        conditions={dental.conditions}
        surfaceNames={dental.surfaces}
        readOnly={readOnly}
        suggestions={suggestionsFor(stateOf(selected))}
        alreadyAdded={(service) => work.some((w) => w.tooth === selected && w.procedure_id === service.id)}
        mine={{ diagnoses: dxFilled.filter((row) => row.teeth.includes(selected)).map((row) => row.description.trim()), work: work.filter((w) => w.tooth === selected).map((w) => ({ id: w.id, label: w.label, done: w.done })) }}
        historyUrl={links.tooth}
        attach={attach}
        encounterId={encounter.id}
        onCondition={(c) => setCondition(selected, c)}
        onSurface={(surface) => toggleSurface(selected, surface)}
        onNote={(note) => setToothNote(selected, note)}
        onAdd={(service) => addService(dental.services.find((x) => x.id === service.id) ?? (service as Service), selected)}
        onDiagnose={() => diagnoseTooth(selected)}
      />
    );
  return (
    <div className="flex flex-col gap-3 pb-3">
      <header className="flex flex-col gap-2">
        <Link href={links.today} className={cn('inline-flex h-9 w-fit items-center gap-1.5 rounded-full px-2.5 text-[13px] font-semibold text-cx-text-2 transition-colors hover:bg-white/70 hover:text-cx-nav-ink', FOCUS)}>
          <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Today’s patients
        </Link>
        <section aria-label="Patient" className="apple-hero flex flex-col gap-3 rounded-[28px] p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:py-5">
          <div className="flex min-w-0 items-center gap-3.5">
            <span className="grid h-14 w-14 shrink-0 place-items-center apple-tile rounded-[16px] text-[17px] font-bold" aria-hidden="true">{initials(patient.name)}</span>
            <div className="min-w-0">
              <h1 className="text-[24px] font-bold leading-7 tracking-[-0.035em] [overflow-wrap:anywhere]">{patient.name}{ageSex && <span className="ml-2 text-[13px] font-medium text-[#3F6B67]">{ageSex}</span>}</h1>
              <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[12px]">
                {patient.uhid && <span className="rounded-full bg-white px-2 py-0.5 font-mono font-semibold">{patient.uhid}</span>}
                {encounter.case_number && <span className="rounded-full bg-white px-2 py-0.5 font-mono font-semibold">Case {encounter.case_number}</span>}
                {encounter.branch && <Badge tone="slate">{encounter.branch}</Badge>}
                {encounter.floor && <Badge tone="slate">{floorLabel(encounter.floor)}</Badge>}
                {dental.finished && <Badge tone="mint">Visit finished</Badge>}
                {next && <span className="inline-flex items-center gap-1 font-medium"><CalendarCheck2 className="h-3.5 w-3.5" aria-hidden="true" /> Next {dayLabel(next.date)}, {time12(next.time)}</span>}
              </div>
            </div>
          </div>
          <div className="flex w-fit flex-wrap items-center gap-2 sm:justify-end">
            <Link href={links.patient} className={cn(BTN, 'h-9 text-[12.5px]')}><UserRound className="h-4 w-4" aria-hidden="true" /> Patient 360</Link>
            {links.record && <Link href={links.record} className={cn(BTN, 'h-9 text-[12.5px]')}><FileText className="h-4 w-4" aria-hidden="true" /> Full record</Link>}
            {dental.medical.print_send_url && <button type="button" onClick={() => setSharing(true)} className={cn(BTN, 'h-9 text-[12.5px]')}><Printer className="h-4 w-4" aria-hidden="true" /> Print & Send</button>}
          </div>
        </section>
        <div role="note" aria-label="Medical history" className={cn('flex flex-wrap items-center gap-1.5 rounded-2xl border px-3.5 py-2.5', dental.alerts.length > 0 ? 'border-[#F4C7C3] bg-[#FFF5F4]' : 'border-[#E3EBF2] bg-white')}>
          <ShieldAlert className={cn('h-4 w-4 shrink-0', dental.alerts.length > 0 ? 'text-[#B42318]' : 'text-[#64748B]')} aria-hidden="true" />
          {allergies.map((a) => <span key={`a${a.label}`} className="rounded-full bg-[#FDECEC] px-2.5 py-0.5 text-[12.5px] font-bold text-[#B42318]">Allergy: {a.label}</span>)}
          {precautions.map((a) => (
            <span key={`p${a.label}`} className={cn('rounded-full px-2.5 py-0.5 text-[12.5px] font-bold [overflow-wrap:anywhere]', a.severity === 'critical' || a.severity === 'high' ? 'bg-[#B42318] text-white' : 'border border-[#F4C7C3] bg-white text-[#B42318]')}>
              {a.severity === 'critical' ? 'Critical: ' : 'Alert: '}{a.label}
            </span>
          ))}
          {conditions.map((a) => <span key={`c${a.label}`} className="rounded-full bg-[#FFF3DC] px-2.5 py-0.5 text-[12.5px] font-bold text-[#9A4A06]">{a.label}</span>)}
          {medicines.length > 0 && <span className="rounded-full bg-[#EDF2F8] px-2.5 py-0.5 text-[12.5px] font-semibold text-[#475569] [overflow-wrap:anywhere]">Takes {medicines.join(', ')}</span>}
          {(dental.medical.record.recent_medicines?.length ?? 0) > 0 && <span className="rounded-full bg-[#E0EEFF] px-2.5 py-0.5 text-[12.5px] font-semibold text-[#1D4ED8] [overflow-wrap:anywhere]">Given in last 30 days: {dental.medical.record.recent_medicines!.join(', ')}</span>}
          {dental.medical.record.blood_group && <span className="rounded-full bg-[#EDF2F8] px-2.5 py-0.5 text-[12.5px] font-bold text-[#475569]">Blood {dental.medical.record.blood_group}</span>}
          {!hasMedicalHistory(dental.medical.record) && dental.alerts.length === 0 && <span className="text-[12.5px] font-semibold text-[#5B6B82]">No medical history recorded. Ask before treating.</span>}
          {dental.medical.editor && !dental.finished && (
            <button type="button" onClick={() => setEditingHistory(true)} className={cn(BTN, 'ml-auto h-9 text-[12.5px]')}>
              <Pencil className="h-3.5 w-3.5" aria-hidden="true" /> {hasMedicalHistory(dental.medical.record) ? 'Update history' : 'Add history'}
            </button>
          )}
        </div>
        {editingHistory && dental.medical.editor && <MedicalHistoryForm record={dental.medical.record} editor={dental.medical.editor} onClose={() => setEditingHistory(false)} />}
        {sharing && dental.medical.print_send_url && <PrintSendDialog url={dental.medical.print_send_url} patientName={patient.name} onClose={() => setSharing(false)} />}
        <ContextStrip context={dental.context} reason={visit?.reason ?? null} />
      </header>

      <VisitNav name={patient.name} warning={warning} groups={groups} current={current} onPick={open} />

      <div className={cn('grid items-start gap-3', onTeeth ? 'xl:grid-cols-[minmax(0,1fr)_420px]' : 'xl:grid-cols-[minmax(0,1fr)_320px]')}>
      <div className="flex min-w-0 flex-col gap-3">
      {draftRestored && !readOnly && (
        <p role="status" className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-cx-amber-bg px-4 py-2.5 text-[13px] font-semibold text-cx-amber-ink">
          <span>We brought back what you had entered on this visit.</span>
          <button type="button" onClick={() => setConfirmDiscard(true)} className={cn('min-h-11 rounded-full px-3 py-1 text-[12.5px] font-bold underline', FOCUS)}>Start again</button>
        </p>
      )}
      {confirmDiscard && (
        <Modal
          open
          onOpenChange={(open) => !open && setConfirmDiscard(false)}
          title="Start this visit again?"
          description="Everything you have entered on this visit and not finished is removed. It cannot be brought back."
          size="sm"
          footer={<><Button tone="ghost" onClick={() => setConfirmDiscard(false)}>Keep my work</Button><Button tone="primary" onClick={discardDraft}>Remove and start again</Button></>}
        >
          <p className="text-[13px] text-cx-text-2">Signed visits and saved records are not touched.</p>
        </Modal>
      )}
      {desk && <p className="rounded-xl bg-cx-blue-bg px-4 py-3 text-[13px] font-semibold text-cx-blue-ink">You are recording this visit for {desk.dentist}, who does not sign in. Everything you save is in {desk.dentist}’s name, with you noted as who recorded it. Root canal, implant, braces and lab records stay with the dentist.</p>}
      {!desk && !canEdit && !dental.finished && <p className="rounded-xl bg-cx-amber-bg px-4 py-3 text-[13px] font-semibold text-cx-amber-ink">You can read this visit but only its doctor can record in it.</p>}
      {(errors?.dental || errors?.booking) && <p role="alert" className="rounded-xl bg-cx-rose-bg px-4 py-3 text-[13px] font-semibold text-cx-rose-ink">{errors.dental ?? errors.booking}</p>}
      {accepting?.accept_url && <AcceptPlanDialog title={accepting.title} canRecordConsent={accepting.can_record_consent} onClose={() => setAccepting(null)} onConfirm={(body) => postTo(accepting.accept_url!, body)} />}
      {completing?.finish_url && (
        <CompleteTreatmentDialog
          label={completing.label}
          tooth={completing.tooth}
          sittings={completing.sittings_total ?? completing.sittings_done}
          outcomes={dental.outcomes}
          conditions={dental.conditions}
          defaultCondition={completing.final_condition}
          onClose={() => setCompleting(null)}
          onConfirm={(body) => postTo(completing.finish_url!, body)}
        />
      )}

      {tab === 'specialty' && (part === 'gums' ? <GumsSection periodontal={dental.periodontal} selectedTooth={selected} /> : <DentalSpecialty data={dental.specialty} part={part} />)}

      {tab === 'orders' && <OrdersSection orders={dental.orders} selectedTooth={selected} />}

      {tab === 'history' && (
        <Panel icon={History} tone="slate" title="Earlier visits" detail="Signed visits, newest first.">
          {dental.history.length === 0 ? <p className="text-[13px] text-cx-text-2">No earlier visit.</p> : (
            <ul className="space-y-2">
              {dental.history.map((h) => (
                <li key={h.id} className="rounded-2xl border border-[#E6EDF7] px-3.5 py-3">
                  <div className="flex justify-between gap-2 text-[13.5px] font-bold text-[#1D2E4A]"><span>{h.date ? dayLabel(h.date) : '—'}</span><span className="text-[12px] font-medium text-cx-text-3">{h.doctor}</span></div>
                  {h.complaint && <p className="text-[12.5px] text-cx-text-2">{h.complaint}</p>}
                  {h.work.length > 0 && <div className="mt-1.5 flex flex-wrap gap-1.5">{h.work.map((w, i) => <Badge key={i} tone="blue">{w}</Badge>)}</div>}
                </li>
              ))}
            </ul>
          )}
        </Panel>
      )}

      {tab === 'treatments' && (care ? <CarePanel care={care} encounterId={encounter.id} open={!readOnly} /> : <p className="text-[13px] text-cx-text-2">No treatment is running for this patient.</p>)}

      {tab === 'today' && (
        <div className="flex flex-col gap-3">
          {!readOnly && (
            <div ref={railRef} className="flex scroll-mt-52 flex-wrap items-center justify-between gap-2 px-1">
              <p className="text-[13px] font-semibold text-[#0E7490]">{guided ? VISIT_STEPS.find((item) => item.key === step)?.hint : 'The whole visit on one page.'}</p>
              <button type="button" onClick={toggleView} className={cn('min-h-9 rounded-full px-3 text-[12.5px] font-bold text-[#0B7A75] underline', FOCUS)}>
                {guided ? 'Show everything on one page' : 'Go step by step'}
              </button>
            </div>
          )}
          {dental.finished && <Happened automation={dental.automation} upcoming={dental.booking.upcoming.map((u) => `${dayLabel(u.date)}, ${time12(u.time)}`)} />}

          <div id="visit-complaint" className="scroll-mt-52" />
          <Step on={shows('complaint')}>
          {guided && dental.continuing.length > 0 && (
            <button type="button" onClick={() => goTo('treatment')} className={cn('flex w-full items-center gap-3 rounded-[22px] border border-[#F2D9A8] bg-[#FFFBF2] px-4 py-3 text-left', FOCUS)}>
              <span aria-hidden="true" className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-[#FFF3DC] text-[#9A4A06]"><Wrench className="h-5 w-5" /></span>
              <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
                <span className="block text-[13.5px] font-bold text-cx-nav-ink">Came back for: {dental.continuing.map((c) => `${c.label}${c.tooth ? ` · tooth ${c.tooth}` : ''}`).join(', ')}</span>
                <span className="block text-[12px] text-cx-text-2">Today’s sitting is already ticked under Treatment.</span>
              </span>
              <ArrowRight className="h-4 w-4 shrink-0 text-[#9A4A06]" aria-hidden="true" />
            </button>
          )}
          <Panel icon={MessageSquareText} tone="amber" title="Chief complaint" detail="From the desk. Tap one or more, or type it in the patient’s words.">
            <div className="flex flex-wrap gap-1.5">
              {dental.complaints.map((c) => {
                const on = complaintKeys.includes(c.key);

                return (
                  <button key={c.key} type="button" disabled={readOnly} aria-pressed={on} onClick={() => toggleComplaint(c.key)} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-[12.5px] font-bold', FOCUS, on ? 'border-[#E9821A] bg-[#FFF3DC] text-[#9A4A06]' : 'border-[#E2E4F6] bg-white text-[#475569] hover:border-[#B9C6D8]')}>
                    {on && <Check className="h-3.5 w-3.5" aria-hidden="true" />} {c.label}
                  </button>
                );
              })}
            </div>
            <input ref={complaintInput} value={complaintText} onChange={(e) => setComplaintText(e.target.value)} disabled={readOnly} placeholder={complaintKeys.includes('other') ? 'Describe the other complaint' : 'Complaint in the patient’s words'} aria-label="Complaint" className={cn(FIELD, 'mt-2.5 h-10')} />
          </Panel>
          </Step>

          <Step on={shows('checkup')}>
          {/* Patient 360's "Treatment plan" and "Write prescription" open the visit at these two parts. */}
          <div id="dental" className="scroll-mt-52"><span id="visit-checkup" />
          <Panel icon={Smile} tone="blue" title="Teeth" detail="Tap a tooth, then what you find. The usual treatments appear to add in one tap.">
            <Odontogram dentition={dentition} onDentition={setDentition} charted={chartedCounts} look={lookOf} selected={selected} onSelect={setSelected} />
            <div className="mt-2.5 flex flex-col gap-1.5">
              {conditionsOnChart.length > 0 && (
                <ul className="flex flex-wrap gap-x-3.5 gap-y-1 text-[12px] text-cx-text-2" aria-label="Findings on the chart">
                  {conditionsOnChart.map((key) => <li key={key} className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full" style={{ background: toneOf(dental.conditions[key]).solid }} aria-hidden="true" />{dental.conditions[key].label}</li>)}
                </ul>
              )}
              <MarkerLegend labels={{ done: 'Done in this visit' }} />
            </div>
            {/* Below the chart on a narrow screen; beside it from `xl`. */}
            {!onTeeth && <div className="mt-3 border-t border-[#EEF2F7] pt-3">{toothPanel}</div>}
          </Panel>
          </div>

          <Panel icon={Stethoscope} tone="teal" title="Clinical examination" detail="Choose a part, the tooth or region it is about, then tap a finding.">
            <ExaminationPanel parts={dental.examination.parts} regions={dental.examination.regions} rows={examRows} onChange={setExamRows} readOnly={readOnly} selectedTooth={selected} />
            {showExam ? (
              <div className="mt-3"><Labelled label="Other notes"><textarea value={findingsText} onChange={(e) => setFindingsText(e.target.value)} disabled={readOnly} rows={2} className={cn(FIELD, 'py-2.5')} /></Labelled></div>
            ) : !readOnly && <button type="button" onClick={() => setShowExam(true)} className={cn('mt-2.5 inline-flex h-8 items-center gap-1 rounded-full px-2.5 text-[12.5px] font-bold text-[#0B7A75] hover:bg-[#F1F5F9]', FOCUS)}><Plus className="h-3.5 w-3.5" aria-hidden="true" /> Add examination notes</button>}
          </Panel>

          </Step>

          <div id="visit-diagnosis" className="scroll-mt-52" />
          <Step on={shows('diagnosis')}>
          <Panel icon={ClipboardList} tone="violet" title="Diagnosis and recommendation" detail="One or more diagnoses, each with its teeth, how severe and how soon. The first is the primary one.">
            <DiagnosisPanel
              rows={dxRows}
              onChange={setDxRows}
              readOnly={readOnly}
              severities={dental.diagnosis.severities}
              priorities={dental.diagnosis.priorities}
              services={dental.services}
              suggestions={suggestions}
              advice={advice}
              onAdvice={setAdvice}
            />
          </Panel>
          </Step>

          <div id="visit-treatment" className="scroll-mt-52" />
          <Step on={shows('treatment')}>
          {dental.continuing.length > 0 && (
            <Panel icon={Wrench} tone="amber" title="Continue treatment" detail="Where you left off. Today’s sitting is ticked; untick it if you are not doing it today.">
              <ul className="flex flex-col gap-3">
                {work.filter((w) => w.id !== null && continuingIds.has(w.id)).map((w) => (
                  <li key={w.key} className="rounded-2xl border border-[#F2D9A8] bg-[#FFFBF2] p-3.5">
                    {w.allDone ? (
                      <ReadyToComplete w={w} readOnly={readOnly} finishUrl={dental.continuing.find((c) => c.id === w.id)?.finish_url ?? null} onComplete={() => setCompleting(dental.continuing.find((c) => c.id === w.id) ?? null)} />
                    ) : (
                      <SittingBlock w={w} readOnly={readOnly} onPatch={(patch) => patchWork(w.key, patch)} conditions={dental.conditions} outcomes={dental.outcomes} lead />
                    )}
                  </li>
                ))}
              </ul>
            </Panel>
          )}

          <Panel icon={FileText} tone="violet" title="Work today" detail="Tick what you did. Anything unticked stays on the plan and is not billed.">
            {!readOnly && (
              <div className="relative mb-3">
                <Search className="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-[#94A3B8]" aria-hidden="true" />
                <input value={serviceQuery} onChange={(e) => setServiceQuery(e.target.value)} placeholder={selected ? `Add any service for tooth ${selected}…` : 'Add any service…'} aria-label="Add a service" className={cn(FIELD, 'h-10 pl-10')} />
                {matches.length > 0 && (
                  <ul className="absolute z-10 mt-1 w-full overflow-hidden rounded-2xl border border-[#E2E4F6] bg-white shadow-cx-card">
                    {matches.map((s) => (
                      <li key={s.id}>
                        <button type="button" onClick={() => addService(s, selected)} className="flex w-full items-center justify-between gap-2 px-4 py-2.5 text-left text-[13px] hover:bg-[#F6F8FC]">
                          <span className="font-semibold text-[#1D2E4A]">{s.name}{s.category && <span className="ml-2 text-[12px] font-medium text-cx-text-3">{s.category}</span>}</span>
                          <span className="text-cx-text-2">{s.price ? rupee(s.price) : 'price not set'}</span>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            )}
            {dental.plans.length > 0 && (
              <div className="mb-3 flex flex-col gap-2">
                {dental.plans.map((plan) => (
                  <div key={plan.id} className="flex flex-wrap items-center gap-2 rounded-2xl bg-[#F6F8FC] px-3 py-2">
                    <span className="text-[13px] font-bold text-[#1D2E4A]">{plan.title}</span>
                    <Badge tone={PLAN_TONE[plan.status] ?? 'slate'}>{PLAN_LABEL[plan.status] ?? humanize(plan.status)}</Badge>
                    <span className="ml-auto flex flex-wrap gap-2">
                      <a href={plan.estimate_url} target="_blank" rel="noreferrer" className={cn(BTN, 'h-9 text-[12.5px]')}>
                        <FileText className="h-4 w-4" aria-hidden="true" /> Print estimate
                      </a>
                      {plan.present_url && !readOnly && <button type="button" onClick={() => postTo(plan.present_url!)} className={cn(BTN, 'h-9 text-[12.5px]')}>Show to patient</button>}
                      {plan.accept_url && !readOnly && <button type="button" onClick={() => setAccepting(plan)} className={cn(BTN, 'h-9 text-[12.5px]')}>Patient accepts</button>}
                    </span>
                  </div>
                ))}
              </div>
            )}
            {work.filter((w) => !(w.id !== null && continuingIds.has(w.id))).length === 0 ? <p className="rounded-2xl bg-[#F6F8FC] px-4 py-5 text-center text-[13px] text-cx-text-2">Nothing yet. Tap a tooth and a finding, or search a service above.</p> : (
              <ul className="flex flex-col gap-2">
                {work.filter((w) => !(w.id !== null && continuingIds.has(w.id))).map((w) => (
                  <li key={w.key} className={cn('flex flex-wrap items-center gap-3 rounded-2xl border px-3.5 py-2.5', w.done ? 'border-[#BDE7DF] bg-[#F4FBF9]' : 'border-[#E6EDF7] bg-white')}>
                    <button type="button" disabled={readOnly} aria-pressed={w.done} aria-label={`Done today: ${w.label}`} onClick={() => setWork((all) => all.map((x) => (x.key === w.key ? { ...x, done: !x.done } : x)))} className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-full border-2', FOCUS, w.done ? 'border-[#0E9F87] bg-[#0E9F87] text-white' : 'border-[#C9D3E1] text-transparent hover:border-[#0E9F87]')}><Check className="h-4 w-4" aria-hidden="true" /></button>
                    {w.tooth && <span className="grid h-9 min-w-9 place-items-center rounded-[11px] bg-cx-blue-bg px-1 text-[12.5px] font-extrabold text-cx-blue-ink">{w.tooth}</span>}
                    <div className="min-w-0 flex-1"><p className="text-[13.5px] font-bold text-[#1D2E4A]">{w.label}{w.surfaces.length > 0 && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">{w.surfaces.join('')}</span>}</p><p className="text-[12px] text-cx-text-3">{w.id ? 'From the plan' : 'New'} · {w.done ? (w.visits > 1 ? `visit ${w.sittingsDone + 1} of ${w.visits} today, ${rupee(amountToday(w))} billed` : 'done today, billed') : 'planned, not billed'}{w.visits > 1 && !w.done && ` · about ${w.visits} visits`}</p></div>
                    <strong className="text-[13.5px] text-[#1D2E4A]">{w.price ? rupee(w.price) : '—'}</strong>
                    {!readOnly && !w.id && <button type="button" aria-label={`Remove ${w.label}`} onClick={() => setWork((all) => all.filter((x) => x.key !== w.key))} className="grid h-8 w-8 place-items-center rounded-full text-[#94A3B8] hover:bg-cx-rose-bg hover:text-cx-rose-ink"><X className="h-4 w-4" aria-hidden="true" /></button>}
                    {w.id !== null && startOf(w.id) && !readOnly && <button type="button" onClick={() => postTo(startOf(w.id!)!)} className={cn(BTN, 'h-8 text-[12px]')}>Start treatment</button>}
                    <button type="button" aria-expanded={detailsOpen.has(w.key)} onClick={() => setDetailsOpen((open) => { const next = new Set(open); if (!next.delete(w.key)) { next.add(w.key); } return next; })} className={cn('inline-flex h-8 items-center rounded-full px-2.5 text-[12px] font-bold text-[#0B7A75] hover:bg-[#F1F5F9]', FOCUS)}>{detailsOpen.has(w.key) ? 'Hide details' : w.priority || w.duration || w.remarks || w.diagnosis ? `Details · ${w.priority ? humanize(w.priority) : 'added'}` : 'Details'}</button>
                    {w.id !== null && itemOf(w.id)?.started_at && !w.done && <span className="basis-full text-[12px] font-semibold text-[#0B7A75]">In progress since {new Date(itemOf(w.id)!.started_at!).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}</span>}
                    {detailsOpen.has(w.key) && <div className="basis-full border-t border-[#E6EDF7] pt-2.5"><TreatmentDetails label={w.label} value={w} readOnly={readOnly} priorities={dental.diagnosis.priorities} diagnoses={dxFilled.map((row) => row.description.trim())} onChange={(patch) => patchWork(w.key, patch)} /></div>}
                    {w.visits > 1 && <div className="basis-full border-t border-[#E6EDF7] pt-2.5"><SittingBlock w={w} readOnly={readOnly} onPatch={(patch) => patchWork(w.key, patch)} conditions={dental.conditions} outcomes={dental.outcomes} /></div>}
                  </li>
                ))}
              </ul>
            )}
          </Panel>
          </Step>

          {repeating && (
            <Modal
              open
              onOpenChange={(open) => !open && setRepeating(null)}
              title={`Repeat ${repeating.number ?? 'this prescription'}?`}
              description="These medicines are added to today's prescription. Read each line before you finish: the dose, how many and the allergy check are yours to confirm."
              size="md"
              footer={<><Button tone="ghost" onClick={() => setRepeating(null)}>Not now</Button><Button tone="primary" onClick={() => repeatPrescription(repeating)}>Repeat these medicines</Button></>}
            >
              <ul className="flex flex-col gap-2 text-[13px]">
                {repeating.items.map((line, k) => (
                  <li key={k} className="rounded-xl bg-[#F6F8FC] px-3 py-2">
                    <strong className="text-cx-nav-ink">{[line.drug_name, line.strength, line.form].filter(Boolean).join(' ')}</strong>
                    <span className="block text-cx-text-2">{[line.dosage, line.frequency, line.duration, line.quantity ? `qty ${line.quantity}` : null, line.timing ? dental.rx.timings[line.timing] ?? line.timing : null].filter(Boolean).join(' · ')}</span>
                  </li>
                ))}
              </ul>
            </Modal>
          )}

          {dental.rx.can_prescribe && (
            <div id="prescriptions" className={cn('scroll-mt-52', !shows('medicines') && 'hidden')}>
            <span id="visit-medicines" />
            <Panel icon={Pill} tone="teal" title="Prescription" detail="One tap adds the usual medicines. Read each line; change anything you need.">
              {dental.rx.issued ? (
                <p className="text-[13px] text-cx-text-2">Prescription {dental.rx.issued.number} was issued with this visit. <a href={dental.rx.issued.print_url} target="_blank" rel="noreferrer" className="font-bold text-[#0B7A75] underline">Print it</a></p>
              ) : (
                <>
                  {!readOnly && (
                    <div className="mb-3 flex flex-wrap gap-1.5">
                      {dental.rx.templates.map((t) => <button key={t.key} type="button" onClick={() => addTemplate(t)} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border border-[#E2E4F6] bg-white px-3 text-[12.5px] font-bold text-[#475569] hover:border-[#B9C6D8]', FOCUS)}><Plus className="h-3.5 w-3.5" aria-hidden="true" />{t.label}</button>)}
                      <button type="button" onClick={() => setRxLines((l) => [...l, { ...BLANK_LINE }])} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[12.5px] font-bold text-[#0B7A75] hover:bg-[#F1F5F9]', FOCUS)}><Plus className="h-3.5 w-3.5" aria-hidden="true" />Another medicine</button>
                    </div>
                  )}
                  {rxLines.length === 0 ? <p className="text-[13px] text-cx-text-2">No medicine. Nothing is prescribed unless you add one.</p> : (
                    <ul className="flex flex-col gap-2">
                      {rxLines.map((line, i) => {
                        const set = (patch: Partial<RxLine>) => setRxLines((all) => all.map((l, j) => (j === i ? { ...l, ...patch } : l)));

                        return (
                          <li key={i} className="grid gap-2 rounded-2xl border border-[#E6EDF7] p-3 sm:grid-cols-12">
                            <input aria-label="Medicine" maxLength={150} value={line.drug_name} onChange={(e) => set({ drug_name: e.target.value })} disabled={readOnly} placeholder="Medicine" className={cn(FIELD, 'h-9 sm:col-span-3')} />
                            <input aria-label="Strength" maxLength={40} value={line.strength ?? ''} onChange={(e) => set({ strength: e.target.value })} disabled={readOnly} placeholder="Strength" className={cn(FIELD, 'h-9 sm:col-span-2')} />
                            <input aria-label="Dose" maxLength={60} value={line.dosage} onChange={(e) => set({ dosage: e.target.value })} disabled={readOnly} placeholder="Dose" className={cn(FIELD, 'h-9 sm:col-span-2')} />
                            <input aria-label="How often" maxLength={30} value={line.frequency} onChange={(e) => set({ frequency: e.target.value })} disabled={readOnly} placeholder="How often" className={cn(FIELD, 'h-9 sm:col-span-3')} />
                            <input aria-label="For how long" maxLength={40} value={line.duration} onChange={(e) => set({ duration: e.target.value })} disabled={readOnly} placeholder="For how long" className={cn(FIELD, 'h-9 sm:col-span-2')} />
                            <input aria-label="How many to give" maxLength={40} value={line.quantity ?? ''} onChange={(e) => set({ quantity: e.target.value })} disabled={readOnly} placeholder="How many, e.g. 10 tablets" className={cn(FIELD, 'h-9 sm:col-span-3')} />
                            <select aria-label="When to take it" value={line.timing ?? ''} onChange={(e) => set({ timing: e.target.value || null })} disabled={readOnly} className={cn(FIELD, 'h-9 sm:col-span-3')}>
                              <option value="">Any time</option>
                              {Object.entries(dental.rx.timings).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                            </select>
                            <input aria-label="Instructions for this medicine" maxLength={255} value={line.instructions ?? ''} onChange={(e) => set({ instructions: e.target.value })} disabled={readOnly} placeholder="Instructions (optional)" className={cn(FIELD, 'h-9 sm:col-span-5')} />
                            {!readOnly ? <button type="button" aria-label={`Remove ${line.drug_name || 'medicine'}`} onClick={() => setRxLines((all) => all.filter((_, j) => j !== i))} className="grid h-9 w-9 place-items-center rounded-full text-[#94A3B8] hover:bg-cx-rose-bg hover:text-cx-rose-ink sm:col-span-1"><X className="h-4 w-4" aria-hidden="true" /></button> : null}
                          </li>
                        );
                      })}
                    </ul>
                  )}
                  {rxFilled.length > 0 && (
                    <p className="mt-2 text-[12px] text-cx-text-2">
                      {dental.rx.prescriber ? `Prescribed by ${dental.rx.prescriber.name}${dental.rx.prescriber.registration ? ` · Reg. No. ${dental.rx.prescriber.registration}` : ''}` : 'Prescribed by you'} · {dayLabel(dental.rx.on)}
                    </p>
                  )}
                  {repeatedFrom && rxFilled.length > 0 && (
                    <p className="mt-2 flex flex-wrap items-center gap-2 rounded-2xl bg-cx-blue-bg px-3.5 py-2 text-[12.5px] font-semibold text-cx-blue-ink">
                      Repeated from {repeatedFrom.number ?? 'an earlier prescription'}: read each line and change what you need.
                      <button type="button" onClick={() => setRepeatedFrom(null)} className={cn('font-bold underline', FOCUS)}>Not a repeat</button>
                    </p>
                  )}
                  {dental.rx.previous.length > 0 && (
                    <details className="mt-3 rounded-2xl border border-[#E6EDF7] bg-[#FAFBFE] px-3.5 py-2.5">
                      <summary className={cn('cursor-pointer text-[13px] font-bold text-cx-nav-ink', FOCUS)}>Earlier prescriptions ({dental.rx.previous.length})</summary>
                      <ul className="mt-2 flex flex-col gap-2">
                        {dental.rx.previous.map((rx) => (
                          <li key={rx.id} className="rounded-xl bg-white p-3 text-[12.5px]">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <span className="font-bold text-cx-nav-ink">{rx.number ?? 'Prescription'}{rx.date ? ` · ${dayLabel(rx.date)}` : ''}{rx.doctor ? ` · ${rx.doctor}` : ''}</span>
                              <span className="flex items-center gap-1.5">
                                {rx.status === 'cancelled' && <Badge tone="slate">Cancelled</Badge>}
                                {rx.print_url && <a href={rx.print_url} target="_blank" rel="noreferrer" className="font-bold text-[#0B7A75] underline">Print</a>}
                                {rx.repeatable && !readOnly && <button type="button" onClick={() => setRepeating(rx)} className={cn('inline-flex h-8 items-center rounded-full border border-[#B9D8D4] bg-white px-3 font-bold text-[#0B7A75] hover:bg-[#F1F8F7]', FOCUS)}>Repeat</button>}
                              </span>
                            </div>
                            <ul className="mt-1.5 text-cx-text-2">
                              {rx.items.map((line, k) => <li key={k}>{[[line.drug_name, line.strength].filter(Boolean).join(' '), line.dosage, line.frequency, line.duration, line.quantity ? `qty ${line.quantity}` : null].filter(Boolean).join(' · ')}</li>)}
                            </ul>
                            {rx.cancellation_reason && <p className="mt-1 text-cx-text-3">Cancelled: {rx.cancellation_reason}</p>}
                          </li>
                        ))}
                      </ul>
                    </details>
                  )}
                  {rxFilled.length > 0 && allergyDocumented && (
                    <label className="mt-3 flex cursor-pointer items-start gap-3 rounded-2xl border border-[#F4C7C3] bg-[#FFF5F4] px-3.5 py-3 text-[13px] text-[#7A271A]">
                      <input type="checkbox" checked={allergyChecked} onChange={(e) => setAllergyChecked(e.target.checked)} className="mt-0.5 h-5 w-5 accent-[#B42318]" />
                      <span><strong className="flex items-center gap-1"><AlertTriangle className="h-4 w-4" aria-hidden="true" /> Allergies on record: {dental.rx.allergy.allergies.map((a) => a.label).join(', ')}</strong>I have checked these against this prescription.</span>
                    </label>
                  )}
                  {rxFilled.length > 0 && dental.rx.allergy.status === 'not_recorded' && <p className="mt-2 text-[12px] font-semibold text-[#9A4A06]">No allergy is recorded for this patient. That is not the same as none: the prescription says so.</p>}
                </>
              )}
            </Panel>
            </div>
          )}

          <div id="visit-finish" className="scroll-mt-52" />
          <Step on={shows('finish')}>
          {!dental.finished && !readOnly && (
            <Panel icon={CalendarCheck2} tone="teal" title="Next visit" detail="Booked when you finish.">
              <label className="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-[#F6F8FC] px-3.5 py-3 text-[13px] font-semibold text-cx-nav-ink">Book the next visit<input type="checkbox" checked={book} onChange={(e) => { setTouched(true); setBook(e.target.checked); }} className="h-5 w-5 accent-[#0E9F87]" /></label>
              {sittings && <p className="mt-2 rounded-2xl bg-cx-teal-bg px-3.5 py-2.5 text-[12.5px] font-semibold text-cx-teal-ink">{sittings.names.join(', ')}: {sittings.count} more {sittings.count === 1 ? 'visit' : 'visits'} to come, booked for you every {sittings.step} days.</p>}
              {!readOnly && firstDay && (
                <div className="mt-2.5 flex flex-wrap items-center gap-1.5" role="group" aria-label="Next visit in">
                  <span className="text-[12px] font-semibold text-cx-text-2">Next visit in</span>
                  {[[3, '3 days'], [7, '1 week'], [14, '2 weeks']].map(([days, label]) => (
                    <button key={days} type="button" onClick={() => pickIn(Number(days))} className={cn('inline-flex h-9 items-center rounded-full border border-[#E2E4F6] bg-white px-3 text-[12.5px] font-bold text-[#475569] hover:border-[#B9C6D8]', FOCUS)}>{label}</button>
                  ))}
                </div>
              )}
              {book && (
                <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                  <Labelled label="Day"><select value={booking.date} onChange={(e) => setBooking({ ...booking, date: e.target.value, time: dental.booking.days.find((d) => d.date === e.target.value)?.times[0] ?? '' })} className="h-10 w-full rounded-full border border-[#E2E4F6] bg-white px-3 text-[13px]">{dental.booking.days.filter((d) => d.times.length > 0).map((d) => <option key={d.date} value={d.date}>{dayLabel(d.date)}</option>)}</select></Labelled>
                  <Labelled label="Time"><select value={booking.time} onChange={(e) => setBooking({ ...booking, time: e.target.value })} className="h-10 w-full rounded-full border border-[#E2E4F6] bg-white px-3 text-[13px]">{times.map((t) => <option key={t} value={t}>{time12(t)}</option>)}</select></Labelled>
                  <Labelled label="Visits"><select value={booking.count} onChange={(e) => setBooking({ ...booking, count: Number(e.target.value) })} className="h-10 w-full rounded-full border border-[#E2E4F6] bg-white px-3 text-[13px]">{[1, 2, 3, 4, 5, 6].map((n) => <option key={n} value={n}>{n}</option>)}</select></Labelled>
                  <Labelled label="Every"><select value={booking.step} onChange={(e) => setBooking({ ...booking, step: Number(e.target.value) })} className="h-10 w-full rounded-full border border-[#E2E4F6] bg-white px-3 text-[13px]">{[[3, '3 days'], [5, '5 days'], [7, 'week'], [14, '2 weeks'], [30, 'month']].map(([n, l]) => <option key={n} value={n}>{l}</option>)}</select></Labelled>
                </div>
              )}
              {!firstDay && <p className="mt-2 text-[12px] text-cx-text-3">No free time in the next three weeks: book from the calendar.</p>}
            </Panel>
          )}
          {!dental.finished && !readOnly && (
            <WillHappen
              automation={dental.automation}
              done={work.filter((w) => w.done).map((w) => w.label)}
              total={total}
              chartChanged={changed.length > 0}
              medicines={rxFilled.length}
              booking={book && booking.date && booking.time ? { first: `${dayLabel(booking.date)}, ${time12(booking.time)}`, count: booking.count } : null}
            />
          )}
          </Step>
        </div>
      )}
      </div>
      {onTeeth ? (
        <aside aria-label="Selected tooth" className="min-w-0">
          <div className="apple-card sticky top-[180px] max-h-[calc(100vh-290px)] overflow-y-auto rounded-[22px] p-4">{toothPanel}</div>
        </aside>
      ) : (
        <VisitSummary
          teeth={[...new Set([...charted.keys(), ...Object.keys(findings).map(Number)])].filter((tooth) => stateOf(tooth) !== 'sound').sort((a, b) => a - b).map((tooth) => ({ tooth, label: dental.conditions[stateOf(tooth)]?.label ?? humanize(stateOf(tooth)) }))}
          diagnoses={dxFilled.map((row) => ({ description: row.description.trim(), teeth: row.teeth }))}
          work={work.filter((w) => w.done).map((w) => ({ key: w.key, label: w.label, tooth: w.tooth, amount: rupee(amountToday(w)) }))}
          medicines={rxFilled.map((line) => line.drug_name)}
          nextVisit={book && booking.date ? dayLabel(booking.date) : next ? dayLabel(next.date) : null}
          total={rupee(dental.finished ? dental.to_bill : total)}
          onTooth={(tooth) => {
            setSelected(tooth);
            open('checkup');
          }}
          onGo={open}
        />
      )}
      </div>

      {tab === 'today' && <div className="h-36 lg:hidden" aria-hidden="true" />}
      {tab === 'today' && (
        <div className="fixed inset-x-3 bottom-[calc(env(safe-area-inset-bottom)+84px)] z-30 rounded-2xl border border-[#D5DEEC] bg-white px-4 py-3 shadow-[0_14px_34px_-16px_rgba(30,50,110,0.45)] lg:sticky lg:inset-x-auto lg:bottom-3 lg:bg-white/95 lg:backdrop-blur">
          <div className="flex flex-wrap items-center gap-3">
            {guided && previousStep && (
              <button type="button" aria-label={`Back to ${labelOfStep(previousStep)}`} onClick={() => goTo(previousStep)} className={cn(BTN, 'h-11 w-11 shrink-0 justify-center px-0')}>
                <ArrowLeft className="h-4 w-4" aria-hidden="true" />
              </button>
            )}
            <div className="min-w-[160px] flex-1">
              <p className="text-[16px] font-bold leading-5 text-[#1D2E4A]">{dental.finished ? 'To pay' : 'To pay today'} {rupee(dental.finished ? dental.to_bill : total)}</p>
              <p className="text-[12px] text-cx-text-2 [overflow-wrap:anywhere]">
                {blockedBySignOff ? 'Write the final notes and tick the sign-off, or untick “Complete the treatment now”.' : blockedByAllergy ? 'Confirm the allergy check above to finish.' : [examRows.length > 0 ? `${examRows.length} examined` : null, changed.length > 0 ? `${changed.length} ${changed.length === 1 ? 'finding' : 'findings'}` : null, dxFilled.length > 0 ? `${dxFilled.length} ${dxFilled.length === 1 ? 'diagnosis' : 'diagnoses'}` : null, doneCount > 0 ? `${doneCount} done today` : null, rxFilled.length > 0 ? `${rxFilled.length} ${rxFilled.length === 1 ? 'medicine' : 'medicines'}` : null].filter(Boolean).join(' · ') || 'Nothing recorded yet'}
              </p>
            </div>
            {!readOnly && <SaveStatus state={save} />}
            {dental.finished ? (
              <>
                <a href={links.summary} target="_blank" rel="noopener" className={cn(BTN, 'h-11')}><FileText className="h-4 w-4" aria-hidden="true" /> Visit summary</a>
                {links.checkout && dental.to_bill > 0 && <Link href={links.checkout} className={cn(BTN_PRIMARY, 'h-11 px-6')}>Take payment</Link>}
                <Link href={links.today} className={cn(BTN, 'h-11')}>Next patient</Link>
              </>
            ) : guided && nextStep ? (
              <div className="ml-auto flex flex-wrap items-center gap-2">
                {(blockedByAllergy || blockedBySignOff) && step !== (blockedByAllergy ? 'medicines' : 'treatment') && (
                  <button type="button" onClick={() => goTo(blockedByAllergy ? 'medicines' : 'treatment')} className={cn(BTN, 'h-11')}>Show me</button>
                )}
                <button type="button" disabled={busy || blockedByAllergy || blockedBySignOff} onClick={finish} title="Ctrl + Enter" className={cn('h-11 rounded-full px-3 text-[13px] font-bold text-[#0B7A75] underline disabled:opacity-60', FOCUS)}>Finish now</button>
                <button type="button" onClick={() => goTo(nextStep)} className={cn('inline-flex h-12 items-center gap-2 rounded-full bg-gradient-to-r from-[#0F766E] to-[#0E7C93] px-6 text-[15px] font-bold text-white', FOCUS)}>
                  Next: {labelOfStep(nextStep)} <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
            ) : (
              <button type="button" disabled={readOnly || busy || blockedByAllergy || blockedBySignOff} onClick={finish} title="Ctrl + Enter" className={cn('ml-auto h-12 rounded-full bg-[#0E9F87] px-7 text-[15px] font-bold text-white disabled:opacity-60', FOCUS)}>{finishLabel}</button>
            )}
          </div>
        </div>
      )}
    </div>
  );
}

/**
 * A treatment of several visits, as the doctor needs it at the chair: which visit this is, its stages (done, today, to come),
 * what was written last time, and a note for next time (one tap per usual phrase). `lead` adds the treatment's own heading
 * and the tick for doing today's visit, for the "continue treatment" card.
 */
function SittingBlock({ w, readOnly, onPatch, conditions, outcomes, lead = false }: { w: Work; readOnly: boolean; onPatch: (patch: Partial<Work>) => void; conditions: Record<string, Condition>; outcomes: { key: string; label: string }[]; lead?: boolean }) {
  const last = isLastSitting(w);
  const hasLastRecord = Boolean(w.lastNote || w.lastMaterials || w.lastPlan || w.lastInstructions);

  return (
    <div className="flex flex-col gap-2.5">
      {lead && (
        <div className="flex flex-wrap items-center gap-3">
          <button type="button" disabled={readOnly} aria-pressed={w.done} aria-label={`Doing visit ${w.sittingsDone + 1} of ${w.label} today`} onClick={() => onPatch({ done: !w.done })} className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full border-2', FOCUS, w.done ? 'border-[#0E9F87] bg-[#0E9F87] text-white' : 'border-[#C9D3E1] bg-white text-transparent hover:border-[#0E9F87]')}><Check className="h-4 w-4" aria-hidden="true" /></button>
          {w.tooth && <span className="grid h-9 min-w-9 place-items-center rounded-[11px] bg-cx-blue-bg px-1 text-[12.5px] font-extrabold text-cx-blue-ink">{w.tooth}</span>}
          <div className="min-w-0 flex-1">
            <p className="text-[14px] font-bold text-[#1D2E4A]">{w.label}</p>
            <p className="text-[12.5px] text-cx-text-2">Visit {w.sittingsDone + 1} of {w.visits}: <strong className="text-[#1D2E4A]">{stageOf(w)}</strong></p>
          </div>
          {w.done && w.price !== null && <span className="text-[12.5px] font-semibold text-cx-text-2">Billed today {rupee(amountToday(w))}</span>}
        </div>
      )}
      <ol className="flex flex-wrap gap-1.5" aria-label="Visits of this treatment">
        {Array.from({ length: w.visits }, (_, i) => {
          const state = i < w.sittingsDone ? 'done' : i === w.sittingsDone ? 'today' : 'later';

          return (
            <li key={i} className={cn('inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[12px] font-bold', state === 'done' ? 'border-[#BDE7DF] bg-[#F4FBF9] text-[#0F6B64]' : state === 'today' ? 'border-[#0B7A75] bg-[#EAF1FF] text-[#1D4ED8]' : 'border-[#E6EDF7] bg-white text-cx-text-3')}>
              {state === 'done' && <Check className="h-3 w-3" aria-hidden="true" />}{i + 1} · {w.stages[i] ?? `Sitting ${i + 1}`}{state === 'today' && ' · today'}
            </li>
          );
        })}
      </ol>
      {hasLastRecord && (
        <div className="flex flex-col gap-1 rounded-xl bg-[#F6F8FC] px-3 py-2 text-[12.5px] text-cx-text-2" aria-label="The last sitting's record">
          <p className="font-bold text-[#1D2E4A]">Last sitting{w.lastDate ? ` (${dayLabel(w.lastDate)})` : ''}</p>
          {w.lastNote && <p><strong className="text-[#1D2E4A]">Done:</strong> {w.lastNote}</p>}
          {w.lastMaterials && <p><strong className="text-[#1D2E4A]">Materials:</strong> {w.lastMaterials}</p>}
          {w.lastPlan && <p><strong className="text-[#1D2E4A]">Left for this sitting:</strong> {w.lastPlan}</p>}
          {w.lastInstructions && <p><strong className="text-[#1D2E4A]">Patient was told:</strong> {w.lastInstructions}</p>}
        </div>
      )}
      {w.done && !readOnly && (
        <div className="flex flex-col gap-1.5">
          <input value={w.note} maxLength={500} onChange={(e) => onPatch({ note: e.target.value })} placeholder="What was done in this sitting" aria-label={`What was done in this sitting of ${w.label}`} className={cn(FIELD, 'h-9')} />
          <div className="flex flex-wrap gap-1.5">
            {quickNotesFor(w.label).map((phrase) => <button key={phrase} type="button" onClick={() => onPatch({ note: w.note ? `${w.note.replace(/[.\s]+$/, '')}. ${phrase}` : phrase })} className={cn('inline-flex h-7 items-center rounded-full border border-[#E6EDF7] bg-white px-2.5 text-[12px] font-semibold text-cx-text-2 hover:border-[#B9C6D8]', FOCUS)}>{phrase}</button>)}
          </div>
          <div className="grid gap-2 sm:grid-cols-2">
            <Labelled label="Materials used"><input value={w.materials} maxLength={300} onChange={(e) => onPatch({ materials: e.target.value })} placeholder="e.g. GP points, sealer" aria-label={`Materials used in ${w.label}`} className={cn(FIELD, 'h-9')} /></Labelled>
            {w.tooth !== null && !w.complete && (
              <Labelled label="Tooth after this sitting">
                <select value={w.sittingCondition} onChange={(e) => onPatch({ sittingCondition: e.target.value })} aria-label={`Condition of tooth ${w.tooth} after this sitting`} className="h-9 w-full rounded-full border border-[#E2E4F6] bg-white px-3 text-[13px]">
                  <option value="">Leave as charted</option>
                  {Object.entries(conditions).map(([key, condition]) => <option key={key} value={key}>{condition.label}</option>)}
                </select>
              </Labelled>
            )}
          </div>
          <Labelled label={last ? 'Anything still pending' : 'Next sitting: the work still to do'}><input value={w.nextPlan} maxLength={500} onChange={(e) => onPatch({ nextPlan: e.target.value })} placeholder={last ? 'e.g. crown to be fitted by the prosthodontist' : `e.g. ${w.stages[w.sittingsDone + 1] ?? 'what comes next'}`} aria-label={`Work still to do on ${w.label}`} className={cn(FIELD, 'h-9')} /></Labelled>
          <Labelled label="Instructions for the patient"><input value={w.nextInstructions} maxLength={500} onChange={(e) => onPatch({ nextInstructions: e.target.value })} placeholder="e.g. no chewing on this side for two days" aria-label={`Instructions for the patient after ${w.label}`} className={cn(FIELD, 'h-9')} /></Labelled>
          {last && (
            <div className="mt-1 flex flex-col gap-2.5 rounded-2xl border border-[#BDE7DF] bg-[#F4FBF9] p-3">
              <p className="text-[12.5px] text-[#0F6B64]">This is the last sitting. The treatment stays open after it: you close it with your final notes and sign-off, now or at a later visit.</p>
              <label className="flex cursor-pointer items-center gap-2.5 text-[13px] font-bold text-[#1D2E4A]">
                <input type="checkbox" checked={w.complete !== null} onChange={(e) => onPatch({ complete: e.target.checked ? blankSignOff(w.sittingCondition || w.finalCondition) : null })} className="h-5 w-5 accent-[#0E9F87]" />
                Complete the treatment now
              </label>
              {w.complete && <SignOffForm value={w.complete} onChange={(complete) => onPatch({ complete })} outcomes={outcomes} conditions={conditions} hasTooth={w.tooth !== null} idPrefix={`signoff-${w.key}`} />}
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/**
 * A treatment whose sittings are all done, still open: the last sitting did not close it. The doctor's own act, with the final
 * notes and a sign-off, is what completes it (from here, in any open visit).
 */
function ReadyToComplete({ w, readOnly, finishUrl, onComplete }: { w: Work; readOnly: boolean; finishUrl: string | null; onComplete: () => void }) {
  return (
    <div className="flex flex-col gap-2.5">
      <div className="flex flex-wrap items-center gap-3">
        {w.tooth && <span className="grid h-9 min-w-9 place-items-center rounded-[11px] bg-cx-blue-bg px-1 text-[12.5px] font-extrabold text-cx-blue-ink">{w.tooth}</span>}
        <div className="min-w-0 flex-1">
          <p className="text-[14px] font-bold text-[#1D2E4A]">{w.label}</p>
          <p className="text-[12.5px] text-cx-text-2">All {w.visits} sittings are done. <strong className="text-[#0F6B64]">Ready to complete.</strong></p>
        </div>
        {finishUrl && !readOnly && <button type="button" onClick={onComplete} className={cn(BTN_PRIMARY, 'h-10 px-5 text-[13px]')}>Complete treatment</button>}
      </div>
      {(w.lastNote || w.lastMaterials || w.lastPlan || w.lastInstructions) && (
        <div className="flex flex-col gap-1 rounded-xl bg-[#F6F8FC] px-3 py-2 text-[12.5px] text-cx-text-2">
          <p className="font-bold text-[#1D2E4A]">Last sitting{w.lastDate ? ` (${dayLabel(w.lastDate)})` : ''}</p>
          {w.lastNote && <p><strong className="text-[#1D2E4A]">Done:</strong> {w.lastNote}</p>}
          {w.lastPlan && <p><strong className="text-[#1D2E4A]">Still pending:</strong> {w.lastPlan}</p>}
          {w.lastInstructions && <p><strong className="text-[#1D2E4A]">Patient was told:</strong> {w.lastInstructions}</p>}
        </div>
      )}
      {!finishUrl && <p className="text-[12px] text-cx-text-3">It is completed from an open visit by the treating doctor.</p>}
    </div>
  );
}

// Re-exported for the Patient 360 dental section, which reads a tooth the same way.
export { toothName };
