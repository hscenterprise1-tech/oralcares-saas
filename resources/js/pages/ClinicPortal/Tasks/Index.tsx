import { useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { AlarmClock, CalendarCheck, Check, CheckCircle2, ListTodo, MessageSquare, Plus } from 'lucide-react';
import { clean, day, Pager, when, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { PillTabs } from '@/clinic/ui/Tabs';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';

type View = 'open' | 'overdue' | 'today' | 'done';
type Priority = 'normal' | 'high' | 'urgent';
type Status = 'open' | 'in_progress' | 'done' | 'cancelled';

interface Task {
  id: number;
  title: string;
  details: string | null;
  priority: Priority;
  status: Status;
  due_on: string | null;
  overdue: boolean;
  assignee: { id: number; name: string } | null;
  created_by: string | null;
  patient: { name: string; uhid: string | null; url: string } | null;
  comments: { id: number; body: string; by: string; at: string }[];
  proof: { name: string | null; url: string } | null;
  can: { edit: boolean; move: boolean };
}

/** `TaskController::index`: the server is the contract. */
interface Props {
  tasks: PagedList<Task>;
  counts: Record<View, number>;
  focus: Task | null;
  filters: { view: View; mine: boolean };
  staff: { id: number; name: string }[];
  me: { id: number; name: string } | null;
  can: { manage: boolean; link_patient: boolean };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const TITLES: Record<View, string> = { open: 'To do', overdue: 'Late', today: 'Due today', done: 'Finished' };
const PRIORITY: Record<Priority, { text: string; tone: string }> = {
  normal: { text: 'Normal', tone: 'bg-[#E6F6F5] text-[#0F766E]' },
  high: { text: 'Important', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  urgent: { text: 'Urgent', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
};

export default function TasksIndex(props: Props) {
  return (
    <ClinicPortalShell title="Tasks">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ tasks, counts, focus, filters, staff, me, can }: Props) {
  const [editing, setEditing] = useState<Task | 'new' | null>(null);
  const [openId, setOpenId] = useState<number | null>(focus?.id ?? null);
  const opened = openId === null ? null : (tasks.data.find((task) => task.id === openId) ?? (focus?.id === openId ? focus : null));
  const show = (view: View, mine = filters.mine) => router.get(window.location.pathname, clean({ view, mine: mine ? 1 : null }), { preserveState: true, preserveScroll: true });
  const move = (task: Task, status: Status) => router.put(`${window.location.pathname}/${task.id}/status`, { status }, { preserveScroll: true, preserveState: true });

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={ListTodo}
        title="Tasks"
        description={can.manage ? 'Give work to your team and see what is still pending.' : 'Your work, and notes to yourself.'}
        actions={
          <Button tone="primary" icon={Plus} onClick={() => setEditing('new')}>
            New task
          </Button>
        }
      />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <KpiCard tone="blue" icon={ListTodo} label="To do" period="All pending" description="All pending tasks" value={String(counts.open)} note={null} href={null} onSelect={() => show('open')} active={filters.view === 'open'} />
        <KpiCard tone="rose" icon={AlarmClock} label="Late" period="Date has passed" description="Late tasks" value={String(counts.overdue)} note={null} href={null} onSelect={() => show('overdue')} active={filters.view === 'overdue'} />
        <KpiCard tone="amber" icon={CalendarCheck} label="Today" period="Due today" description="Tasks due today" value={String(counts.today)} note={null} href={null} onSelect={() => show('today')} active={filters.view === 'today'} />
        <KpiCard tone="mint" icon={CheckCircle2} label="Finished" period="Done or removed" description="Finished tasks" value={String(counts.done)} note={null} href={null} onSelect={() => show('done')} active={filters.view === 'done'} />
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">{TITLES[filters.view]}</h2>
        {can.manage && me && (
          <PillTabs
            label="Whose tasks"
            value={filters.mine ? 'mine' : 'team'}
            onChange={(key) => show(filters.view, key === 'mine')}
            options={[
              { key: 'team', label: 'Whole team' },
              { key: 'mine', label: 'Only mine' },
            ]}
          />
        )}
      </div>

      {tasks.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title="Nothing here" description={filters.view === 'open' ? 'Press “New task” to write down something that has to be done.' : 'No tasks in this list.'} />
        </section>
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/70')}>
          {tasks.data.map((task) => {
            const finished = task.status === 'done' || task.status === 'cancelled';

            return (
              <li key={task.id} className="flex items-start gap-3 p-4">
                <button
                  type="button"
                  disabled={!task.can.move}
                  onClick={() => move(task, finished ? 'open' : 'done')}
                  aria-label={finished ? `Open “${task.title}” again` : `Mark “${task.title}” as done`}
                  className={cn(
                    'mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-full border-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75] focus-visible:ring-offset-2 disabled:opacity-40',
                    task.status === 'done' ? 'border-transparent bg-[#14917F] text-white' : 'border-[#9CC9D3] text-transparent hover:text-[#14917F]',
                  )}
                >
                  <Check className="h-[18px] w-[18px]" strokeWidth={3} aria-hidden="true" />
                </button>
                <div className="min-w-0 flex-1">
                  <button type="button" onClick={() => setOpenId(task.id)} className="block w-full text-left">
                    <span className={cn('block break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline', finished && 'text-cx-text-2 line-through')}>{task.title}</span>
                  </button>
                  <p className="mt-0.5 text-[12.5px] text-cx-text-2">
                    {task.assignee ? `For ${task.assignee.name}` : 'Not given to anyone yet'}
                    {task.patient && (
                      <>
                        {' · '}
                        <Link href={task.patient.url} className="font-semibold text-[#0F766E] hover:underline">
                          {task.patient.name}
                        </Link>
                      </>
                    )}
                  </p>
                  <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11.5px] font-semibold">
                    {task.priority !== 'normal' && <span className={cn('rounded-full px-2.5 py-0.5', PRIORITY[task.priority].tone)}>{PRIORITY[task.priority].text}</span>}
                    {task.due_on && <span className={cn('rounded-full px-2.5 py-0.5', task.overdue ? 'bg-cx-rose-bg text-cx-rose-ink' : 'bg-[#EEF2F6] text-cx-text-2')}>{task.overdue ? 'Late · ' : 'By '}{day(task.due_on)}</span>}
                    {task.status === 'in_progress' && <span className="rounded-full bg-[#E0EEFF] px-2.5 py-0.5 text-[#1D4ED8]">Being worked on</span>}
                    {task.status === 'cancelled' && <span className="rounded-full bg-[#EEF2F6] px-2.5 py-0.5 text-cx-text-2">Removed</span>}
                    {task.proof && <span className="rounded-full bg-cx-green-bg px-2.5 py-0.5 text-cx-green-ink">Proof added</span>}
                    {task.comments.length > 0 && (
                      <span className="inline-flex items-center gap-1 text-cx-text-2">
                        <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                        {task.comments.length}
                        <span className="sr-only"> notes</span>
                      </span>
                    )}
                  </div>
                </div>
                <Button size="sm" onClick={() => setOpenId(task.id)}>
                  Open
                </Button>
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={tasks} query={{ view: filters.view, mine: filters.mine ? 1 : null }} />

      {opened && (
        <Details
          task={opened}
          onClose={() => setOpenId(null)}
          onEdit={() => {
            setOpenId(null);
            setEditing(opened);
          }}
          onMove={(status) => move(opened, status)}
        />
      )}
      {editing && <TaskForm task={editing === 'new' ? null : editing} staff={staff} me={me} can={can} onClose={() => setEditing(null)} />}
    </div>
  );
}

function Details({ task, onClose, onEdit, onMove }: { task: Task; onClose: () => void; onEdit: () => void; onMove: (status: Status) => void }) {
  const note = useForm({ body: '' });
  const send = (event: FormEvent) => {
    event.preventDefault();
    note.post(`${window.location.pathname}/${task.id}/comments`, { preserveScroll: true, preserveState: true, onSuccess: () => note.reset() });
  };
  const finished = task.status === 'done' || task.status === 'cancelled';
  const proof = useForm<{ file: File | null }>({ file: null });
  const upload = (file: File) => {
    proof.transform(() => ({ file }));
    proof.post(`${window.location.pathname}/${task.id}/proof`, { preserveScroll: true, preserveState: true, forceFormData: true });
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={task.title}
      description={[task.assignee ? `For ${task.assignee.name}` : 'Not given to anyone yet', task.created_by ? `written by ${task.created_by}` : null, task.due_on ? `by ${day(task.due_on)}` : null].filter(Boolean).join(' · ')}
      size="md"
      footer={
        <>
          {task.can.edit && !finished && (
            <Button tone="ghost" onClick={() => onMove('cancelled')}>
              Remove
            </Button>
          )}
          {task.can.edit && <Button onClick={onEdit}>Change</Button>}
          {task.can.move && task.status === 'open' && <Button onClick={() => onMove('in_progress')}>I am on it</Button>}
          {task.can.move && (
            <Button tone="primary" icon={finished ? undefined : Check} onClick={() => onMove(finished ? 'open' : 'done')}>
              {finished ? 'Open again' : 'Done'}
            </Button>
          )}
        </>
      }
    >
      <div className="space-y-4">
        {task.details && <p className="whitespace-pre-line break-words text-[13.5px] text-cx-nav-ink">{task.details}</p>}
        {task.patient && (
          <p className="text-[13px] text-cx-text-2">
            Patient:{' '}
            <Link href={task.patient.url} className="font-semibold text-[#0F766E] hover:underline">
              {task.patient.name}
            </Link>
          </p>
        )}
        <div>
          <h3 className="mb-2 text-[12.5px] font-bold text-cx-nav-ink">Proof of work</h3>
          {task.proof ? (
            <a href={task.proof.url} className="block break-words rounded-xl bg-cx-green-bg px-3 py-2 text-[13px] font-semibold text-cx-green-ink hover:underline">
              Open {task.proof.name ?? 'the file'}
            </a>
          ) : (
            <p className="text-[12.5px] text-cx-text-2">No photo or file yet.</p>
          )}
          {task.can.move && (
            <label className="mt-2 inline-flex min-h-[40px] cursor-pointer items-center rounded-full border border-cx-line bg-white px-4 text-[13px] font-semibold text-[#0F766E] focus-within:ring-2 focus-within:ring-[#0B7A75] hover:bg-[#F0FDFA]">
              {proof.processing ? 'Adding…' : task.proof ? 'Change photo or file' : 'Add photo or file'}
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,application/pdf"
                className="sr-only"
                disabled={proof.processing}
                onChange={(event) => {
                  const file = event.target.files?.[0];
                  if (file) {
                    upload(file);
                  }
                  event.target.value = '';
                }}
              />
            </label>
          )}
          {proof.errors.file && <p role="alert" className="mt-1 text-[12px] text-[#B42318]">{proof.errors.file}</p>}
        </div>
        <div>
          <h3 className="mb-2 text-[12.5px] font-bold text-cx-nav-ink">Notes</h3>
          {task.comments.length === 0 && <p className="text-[12.5px] text-cx-text-2">No notes yet.</p>}
          <ul className="space-y-2">
            {task.comments.map((comment) => (
              <li key={comment.id} className="rounded-xl bg-[#F4F8FB] px-3 py-2">
                <p className="whitespace-pre-line break-words text-[13px] text-cx-nav-ink">{comment.body}</p>
                <p className="mt-0.5 text-[11.5px] text-cx-text-2">
                  {comment.by} · {when(comment.at)}
                </p>
              </li>
            ))}
          </ul>
          <form onSubmit={send} className="mt-3 flex items-start gap-2">
            <div className="min-w-0 flex-1">
              <Input aria-label="Add a note" placeholder="Write what happened" maxLength={1000} value={note.data.body} onChange={(event) => note.setData('body', event.target.value)} />
              {note.errors.body && <p role="alert" className="mt-1 text-[12px] text-[#B42318]">{note.errors.body}</p>}
            </div>
            <Button type="submit" loading={note.processing} disabled={note.data.body.trim() === ''}>
              Add
            </Button>
          </form>
        </div>
      </div>
    </Modal>
  );
}

function TaskForm({ task, staff, me, can, onClose }: { task: Task | null; staff: Props['staff']; me: Props['me']; can: Props['can']; onClose: () => void }) {
  const form = useForm({
    title: task?.title ?? '',
    details: task?.details ?? '',
    priority: task?.priority ?? ('normal' as Priority),
    due_on: task?.due_on ?? '',
    assigned_employee_id: String(task ? (task.assignee?.id ?? '') : (me?.id ?? '')),
    patient_uhid: task?.patient?.uhid ?? '',
  });
  const save = (event: FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, preserveState: true, onSuccess: onClose };
    if (task) {
      form.put(`${window.location.pathname}/${task.id}`, options);
    } else {
      form.post(window.location.pathname, options);
    }
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={task ? 'Change task' : 'New task'}
      size="md"
      footer={
        <>
          <Button tone="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button tone="primary" type="submit" form="task-form" loading={form.processing}>
            Save
          </Button>
        </>
      }
    >
      <form id="task-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
        <Field label="What has to be done" htmlFor="task-title" required error={form.errors.title} className="sm:col-span-2">
          <Input id="task-title" required maxLength={160} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} placeholder="For example: call the lab about the crown" />
        </Field>
        {can.manage && (
          <Field label="Who will do it" htmlFor="task-who" error={form.errors.assigned_employee_id}>
            <Select id="task-who" value={form.data.assigned_employee_id} onChange={(event) => form.setData('assigned_employee_id', event.target.value)} options={staff.map((person) => ({ value: String(person.id), label: person.name }))} placeholder="Decide later" />
          </Field>
        )}
        <Field label="By which day" htmlFor="task-due" error={form.errors.due_on}>
          <Input id="task-due" type="date" value={form.data.due_on} onChange={(event) => form.setData('due_on', event.target.value)} />
        </Field>
        <Field label="How important" htmlFor="task-priority" error={form.errors.priority}>
          <Select id="task-priority" value={form.data.priority} onChange={(event) => form.setData('priority', event.target.value as Priority)} options={(Object.keys(PRIORITY) as Priority[]).map((key) => ({ value: key, label: PRIORITY[key].text }))} />
        </Field>
        {can.link_patient && (
          <Field label="Patient file number" htmlFor="task-patient" error={form.errors.patient_uhid} hint="Only if the task is about a patient">
            <Input id="task-patient" maxLength={60} value={form.data.patient_uhid} onChange={(event) => form.setData('patient_uhid', event.target.value)} />
          </Field>
        )}
        <Field label="More detail" htmlFor="task-details" error={form.errors.details} className="sm:col-span-2">
          <Textarea id="task-details" maxLength={2000} value={form.data.details} onChange={(event) => form.setData('details', event.target.value)} />
        </Field>
      </form>
    </Modal>
  );
}
