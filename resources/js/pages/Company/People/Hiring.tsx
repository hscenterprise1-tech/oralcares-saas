import React, { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Briefcase, CalendarClock, Plus, UserPlus, Users } from 'lucide-react';
import {
  CrmButton,
  CrmCard,
  CrmDataState,
  CrmFormField,
  CrmInput,
  CrmModal,
  CrmPageHead,
  CrmPageStat,
  CrmSelect,
  CrmStatusPill,
  CrmTextarea,
  humanize,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { FieldError } from './components/RecordSections';
import { employeeDate } from './employeeStatus';

interface Candidate {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  stage: string;
  /** Set once somebody with this e-mail has an employee record. */
  employee_id: number | null;
  next_step_on: string | null;
  notes: string | null;
}

interface Opening {
  id: number;
  title: string;
  department: string | null;
  positions: number;
  status: 'open' | 'closed';
  description: string | null;
  candidates: Candidate[];
}

interface Props {
  openings: Opening[];
  departments: Array<{ id: number; name: string }>;
  stages: string[];
}

export default function Hiring({ openings, departments, stages }: Props) {
  const [opening, setOpening] = useState(false);
  const [addingTo, setAddingTo] = useState<Opening | null>(null);
  const [editing, setEditing] = useState<Candidate | null>(null);

  const position = useForm({ title: '', department_id: '', positions: '1', description: '' });
  const candidate = useForm({ name: '', email: '', phone: '', notes: '' });
  const progress = useForm({ stage: 'applied', next_step_on: '', notes: '' });

  /* A closed position is not being hired for, so its candidates are not counted. */
  const people = openings.filter((row) => row.status === 'open').flatMap((row) => row.candidates);
  const active = people.filter((row) => !['hired', 'rejected'].includes(row.stage));

  const openPosition = (event: React.FormEvent) => {
    event.preventDefault();
    position.post('/company/people/hiring', {
      preserveScroll: true,
      onSuccess: () => {
        position.reset();
        setOpening(false);
      },
    });
  };

  const addCandidate = (event: React.FormEvent) => {
    event.preventDefault();
    candidate.post(`/company/people/hiring/${addingTo!.id}/candidates`, {
      preserveScroll: true,
      onSuccess: () => {
        candidate.reset();
        setAddingTo(null);
      },
    });
  };

  const saveProgress = (event: React.FormEvent) => {
    event.preventDefault();
    progress.put(`/company/people/candidates/${editing!.id}`, { preserveScroll: true, onSuccess: () => setEditing(null) });
  };

  const edit = (row: Candidate) => {
    progress.setData({ stage: row.stage, next_step_on: row.next_step_on ?? '', notes: row.notes ?? '' });
    setEditing(row);
  };

  return (
    <PeopleShell title="Hiring">
      <CrmPageHead
        eyebrow="People"
        title="Hiring"
        stats={
          <>
            <CrmPageStat icon={Briefcase} value={openings.filter((row) => row.status === 'open').length} caption="Open positions" />
            <CrmPageStat icon={Users} value={active.length} caption="Candidates in progress" />
            <CrmPageStat icon={CalendarClock} value={active.filter((row) => row.stage === 'interview').length} caption="At interview" />
          </>
        }
        actions={
          <CrmButton tone="primary" icon={Plus} onClick={() => setOpening(true)}>
            Open a position
          </CrmButton>
        }
      />

      {openings.length === 0 ? (
        <CrmDataState kind="empty" icon={Briefcase} title="No positions yet" description="Open a position, then track each candidate from application to joining." />
      ) : (
        <div className="space-y-3">
          {[openings.filter((row) => row.status === 'open'), openings.filter((row) => row.status !== 'open')].map((group, closed) => {
            if (group.length === 0) return null;

            const cards = (
              <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
          {group.map((row) => (
            <CrmCard key={row.id} className="p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <h2 className="break-words text-[15px] font-semibold text-ovs-crm-text-primary">{row.title}</h2>
                  <p className="text-[12px] text-ovs-crm-text-secondary">
                    {[row.department, `${row.positions} ${row.positions === 1 ? 'seat' : 'seats'}`].filter(Boolean).join(' · ')}
                  </p>
                </div>
                <CrmStatusPill tone={row.status === 'open' ? 'good' : 'neutral'}>{humanize(row.status)}</CrmStatusPill>
              </div>
              {row.description && <p className="mt-2 break-words text-[13px] text-ovs-crm-text-secondary">{row.description}</p>}

              <ul className="mt-3 space-y-2">
                {row.candidates.map((person) => (
                  <li key={person.id} className="flex flex-wrap items-center gap-2">
                    <button type="button" onClick={() => edit(person)} className="crm-row flex min-w-0 flex-1 basis-[240px] flex-wrap items-center gap-x-3 gap-y-1 rounded-[16px] px-3.5 py-3 text-left">
                      <span className="min-w-0 flex-1 basis-[150px]">
                        <span className="block break-words text-[13.5px] font-medium text-ovs-crm-text-primary">{person.name}</span>
                        <span className="block break-words text-[12px] text-ovs-crm-text-secondary">
                          {[person.phone, person.email, person.next_step_on && `next ${employeeDate(person.next_step_on)}`].filter(Boolean).join(' · ') || 'No contact details'}
                        </span>
                      </span>
                      <CrmStatusPill tone={person.stage === 'hired' ? 'good' : person.stage === 'rejected' ? 'neutral' : person.stage === 'offer' ? 'warn' : 'info'}>
                        {humanize(person.stage)}
                      </CrmStatusPill>
                    </button>

                    {/* Hiring ends where the employee record begins: carry the details across instead of retyping them. */}
                    {person.stage === 'hired' &&
                      (person.employee_id ? (
                        <Link href={`/company/people/employees/${person.employee_id}`} className="shrink-0 text-[12.5px] font-medium text-ovs-crm-accent">
                          On the books
                        </Link>
                      ) : (
                        <Link href={`/company/people/employees/create?candidate=${person.id}`} className="shrink-0 rounded-full border border-ovs-crm-line px-3 py-1.5 text-[12.5px] font-medium text-ovs-crm-accent">
                          Add as employee
                        </Link>
                      ))}
                  </li>
                ))}
              </ul>
              {row.candidates.length === 0 && <p className="mt-3 text-[13px] text-ovs-crm-text-muted">No candidates yet.</p>}

              <div className="mt-4 flex flex-wrap gap-2">
                {row.status === 'open' && (
                  <CrmButton size="sm" icon={UserPlus} onClick={() => setAddingTo(row)}>
                    Add candidate
                  </CrmButton>
                )}
                <CrmButton
                  size="sm"
                  onClick={() => router.post(`/company/people/hiring/${row.id}/status`, { status: row.status === 'open' ? 'closed' : 'open' }, { preserveScroll: true })}
                >
                  {row.status === 'open' ? 'Close position' : 'Reopen'}
                </CrmButton>
              </div>
            </CrmCard>
          ))}
              </div>
            );

            return closed ? (
              <details key="closed">
                <summary className="mb-3 cursor-pointer text-[13px] font-semibold text-ovs-crm-text-secondary">
                  Closed positions ({group.length})
                </summary>
                {cards}
              </details>
            ) : (
              <div key="open">{cards}</div>
            );
          })}
        </div>
      )}

      <CrmModal
        open={opening}
        onClose={() => setOpening(false)}
        title="Open a position"
        footer={
          <>
            <CrmButton onClick={() => setOpening(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="new-position" disabled={position.processing}>
              Open position
            </CrmButton>
          </>
        }
      >
        <form id="new-position" onSubmit={openPosition} className="flex flex-col gap-3.5">
          <CrmFormField label="Job title" required>
            <CrmInput required value={position.data.title} onChange={(e) => position.setData('title', e.target.value)} />
            <FieldError message={position.errors.title} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Department">
              <CrmSelect value={position.data.department_id} onChange={(e) => position.setData('department_id', e.target.value)}>
                <option value="">Not set</option>
                {departments.map((department) => (
                  <option key={department.id} value={department.id}>
                    {department.name}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Seats" required>
              <CrmInput type="number" min={1} required value={position.data.positions} onChange={(e) => position.setData('positions', e.target.value)} />
            </CrmFormField>
          </div>
          <CrmFormField label="About the job">
            <CrmTextarea rows={3} value={position.data.description} onChange={(e) => position.setData('description', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmModal
        open={addingTo !== null}
        onClose={() => setAddingTo(null)}
        title={`Candidate for ${addingTo?.title ?? ''}`}
        footer={
          <>
            <CrmButton onClick={() => setAddingTo(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="new-candidate" disabled={candidate.processing}>
              Add candidate
            </CrmButton>
          </>
        }
      >
        <form id="new-candidate" onSubmit={addCandidate} className="flex flex-col gap-3.5">
          <CrmFormField label="Name" required>
            <CrmInput required value={candidate.data.name} onChange={(e) => candidate.setData('name', e.target.value)} />
            <FieldError message={candidate.errors.name} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Phone">
              <CrmInput value={candidate.data.phone} onChange={(e) => candidate.setData('phone', e.target.value)} />
            </CrmFormField>
            <CrmFormField label="Email">
              <CrmInput type="email" value={candidate.data.email} onChange={(e) => candidate.setData('email', e.target.value)} />
              <FieldError message={candidate.errors.email} />
            </CrmFormField>
          </div>
          <CrmFormField label="Note">
            <CrmTextarea rows={2} value={candidate.data.notes} onChange={(e) => candidate.setData('notes', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmModal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={editing?.name ?? ''}
        footer={
          <>
            <CrmButton onClick={() => setEditing(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="candidate-progress" disabled={progress.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form id="candidate-progress" onSubmit={saveProgress} className="flex flex-col gap-3.5">
          <CrmFormField label="Stage" required>
            <CrmSelect value={progress.data.stage} onChange={(e) => progress.setData('stage', e.target.value)}>
              {stages.map((stage) => (
                <option key={stage} value={stage}>
                  {humanize(stage)}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Next step on">
            <CrmInput type="date" value={progress.data.next_step_on} onChange={(e) => progress.setData('next_step_on', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="Notes">
            <CrmTextarea rows={3} value={progress.data.notes} onChange={(e) => progress.setData('notes', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>
    </PeopleShell>
  );
}
