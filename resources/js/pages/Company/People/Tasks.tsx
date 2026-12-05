import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Check, CheckSquare, Pencil, Plus, Trash2 } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmSelect,
  CrmStatusPill,
  CrmTextarea,
  useCrmConfirm,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { FieldError } from './components/RecordSections';
import { employeeDate } from './employeeStatus';

interface Task {
  id: number;
  title: string;
  notes: string | null;
  priority: 'low' | 'normal' | 'high';
  due_on: string | null;
  overdue: boolean;
  done: boolean;
  assignee: string | null;
  assignee_id: number;
  mine: boolean;
  by: string | null;
  removable: boolean;
}

interface Props {
  tasks: Task[];
  employees: Array<{ id: number; name: string }>;
  myEmployeeId: number | null;
}

export default function Tasks({ tasks, employees, myEmployeeId }: Props) {
  const [editing, setEditing] = useState<Task | 'new' | null>(null);
  const { confirm, dialog } = useCrmConfirm();
  const blank = { title: '', notes: '', assignee_id: String(myEmployeeId ?? ''), priority: 'normal', due_on: '' };
  const form = useForm(blank);

  const open = (task: Task | 'new') => {
    form.clearErrors();
    form.setData(
      task === 'new'
        ? blank
        : { title: task.title, notes: task.notes ?? '', assignee_id: String(task.assignee_id), priority: task.priority, due_on: task.due_on ?? '' },
    );
    setEditing(task);
  };

  const save = (event: React.FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => setEditing(null) };

    if (editing && editing !== 'new') {
      form.put(`/company/work/${editing.id}`, options);
    } else {
      form.post('/company/work', options);
    }
  };

  const remove = (task: Task) =>
    confirm({
      title: 'Remove this task?',
      description: `${task.title} will be deleted.`,
      confirmLabel: 'Remove',
      destructive: true,
      onConfirm: () => router.delete(`/company/work/${task.id}`, { preserveScroll: true }),
    });

  const column = (heading: string, rows: Task[], empty: string) => (
    <CrmCard className="p-5">
      <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">
        {heading} <span className="text-ovs-crm-text-muted">· {rows.filter((row) => !row.done).length} open</span>
      </h2>
      {rows.length === 0 ? (
        <CrmEmpty compact icon={CheckSquare} title={empty} />
      ) : (
        <ul className="space-y-2">
          {rows.map((task) => (
            <li key={task.id} className="crm-row flex items-start gap-3 rounded-[16px] px-3.5 py-3">
              <button
                type="button"
                aria-pressed={task.done}
                aria-label={task.done ? `Reopen ${task.title}` : `Mark ${task.title} done`}
                onClick={() => router.post(`/company/work/${task.id}/toggle`, {}, { preserveScroll: true })}
                className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${task.done ? 'bg-[#2FA96B] text-white' : 'border-2 border-[#B9BFD0]'}`}
              >
                {task.done && <Check className="h-3.5 w-3.5" aria-hidden="true" />}
              </button>
              <span className="min-w-0 flex-1">
                <span className={`block break-words text-[13.5px] font-medium ${task.done ? 'text-ovs-crm-text-muted line-through' : 'text-ovs-crm-text-primary'}`}>
                  {task.title}
                </span>
                {task.notes && <span className="block whitespace-pre-line break-words text-[12.5px] text-ovs-crm-text-secondary">{task.notes}</span>}
                <span className="mt-1 flex flex-wrap items-center gap-2 text-[12px] text-ovs-crm-text-secondary">
                  {task.mine ? `from ${task.by ?? '—'}` : `for ${task.assignee ?? '—'}`}
                  {task.due_on && <CrmStatusPill tone={task.overdue ? 'warn' : 'neutral'}>{task.overdue ? 'Late' : 'Due'} {employeeDate(task.due_on)}</CrmStatusPill>}
                  {task.priority === 'high' && !task.done && <CrmStatusPill tone="warn">High</CrmStatusPill>}
                </span>
              </span>
              {task.removable && (
                <button type="button" onClick={() => open(task)} aria-label={`Edit ${task.title}`} className="text-ovs-crm-text-secondary">
                  <Pencil className="h-4 w-4" aria-hidden="true" />
                </button>
              )}
              {task.removable && (
                <button type="button" onClick={() => remove(task)} aria-label={`Remove ${task.title}`} className="text-[#C0362C]">
                  <Trash2 className="h-4 w-4" aria-hidden="true" />
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
    </CrmCard>
  );

  return (
    <PeopleShell title="Tasks">
      <CrmPageHead
        eyebrow="People"
        title="Tasks"
        description="Internal work for the team. Sales follow-ups stay in CRM."
        actions={
          <CrmButton tone="primary" icon={Plus} onClick={() => open('new')}>
            Add task
          </CrmButton>
        }
      />

      <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
        {column('For me', tasks.filter((task) => task.mine), 'Nothing on your list')}
        {column('For others', tasks.filter((task) => !task.mine), 'Nothing given to others')}
      </div>

      <CrmModal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing === 'new' ? 'Add a task' : 'Edit task'}
        footer={
          <>
            <CrmButton onClick={() => setEditing(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="task-form" disabled={form.processing}>
              {editing === 'new' ? 'Add' : 'Save'}
            </CrmButton>
          </>
        }
      >
        <form id="task-form" onSubmit={save} className="flex flex-col gap-3.5">
          <CrmFormField label="Task" required>
            <CrmInput required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            <FieldError message={form.errors.title} />
          </CrmFormField>
          <CrmFormField label="For" required>
            <CrmSelect value={form.data.assignee_id} onChange={(e) => form.setData('assignee_id', e.target.value)}>
              <option value="">Choose a person</option>
              {employees.map((person) => (
                <option key={person.id} value={person.id}>
                  {person.name}
                </option>
              ))}
            </CrmSelect>
            <FieldError message={form.errors.assignee_id} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Due on">
              <CrmInput type="date" value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Priority">
              <CrmSelect value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>
                <option value="low">Low</option>
                <option value="normal">Normal</option>
                <option value="high">High</option>
              </CrmSelect>
            </CrmFormField>
          </div>
          <CrmFormField label="Note">
            <CrmTextarea rows={3} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>
      {dialog}
    </PeopleShell>
  );
}
