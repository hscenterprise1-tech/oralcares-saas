import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Plus, Star, Target } from 'lucide-react';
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

interface Props {
  goals: Array<{
    id: number;
    employee: string | null;
    title: string;
    due_on: string | null;
    metric: string | null;
    target: number | null;
    starts_on: string | null;
    achieved: number | null;
    progress: number;
  }>;
  metrics: Record<string, string>;
  reviews: Array<{
    id: number;
    employee: string | null;
    period: string;
    rating: number;
    strengths: string | null;
    improvements: string | null;
    shared: boolean;
    reviewer: string | null;
  }>;
  employees: Array<{ id: number; name: string }>;
  can: { manage: boolean };
}

/** The first day of this month, on the viewer's own calendar. */
const monthStart = () => {
  const now = new Date();

  return new Date(now.getFullYear(), now.getMonth(), 1).toLocaleDateString('en-CA');
};

export default function Performance({ goals, metrics, reviews, employees, can }: Props) {
  const [adding, setAdding] = useState<'goal' | 'review' | null>(null);
  const [editingGoal, setEditingGoal] = useState<number | null>(null);
  const { confirm, dialog } = useCrmConfirm();
  const goal = useForm({ employee_id: '', title: '', metric: 'deals_won', target: '', starts_on: monthStart(), due_on: '' });
  const review = useForm({ employee_id: '', period: '', rating: '3', strengths: '', improvements: '' });

  const openGoal = (row?: Props['goals'][number]) => {
    goal.clearErrors();
    goal.setData({
      employee_id: '',
      title: row?.title ?? '',
      metric: row ? (row.metric ?? '') : 'deals_won',
      target: row?.target ? String(row.target) : '',
      starts_on: row?.starts_on ?? monthStart(),
      due_on: row?.due_on ?? '',
    });
    setEditingGoal(row?.id ?? null);
    setAdding('goal');
  };

  const done = () => {
    goal.reset();
    review.reset();
    setAdding(null);
  };

  const people = (value: string, onChange: (next: string) => void) => (
    <CrmSelect value={value} onChange={(e) => onChange(e.target.value)}>
      <option value="">Choose a person</option>
      {employees.map((person) => (
        <option key={person.id} value={person.id}>
          {person.name}
        </option>
      ))}
    </CrmSelect>
  );

  return (
    <PeopleShell title="Performance">
      <CrmPageHead
        eyebrow="People"
        title="Goals and reviews"
        description={can.manage ? 'A review stays with HR until you share it.' : 'Your goals, and the reviews shared with you.'}
        actions={
          can.manage ? (
            <>
              <CrmButton tone="primary" icon={Plus} onClick={() => openGoal()}>
                Set a goal
              </CrmButton>
              <CrmButton icon={Star} onClick={() => setAdding('review')}>
                Write a review
              </CrmButton>
            </>
          ) : undefined
        }
      />

      <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Goals</h2>
          {goals.length === 0 ? (
            <CrmEmpty compact icon={Target} title="No goals yet" />
          ) : (
            <ul className="space-y-2">
              {goals.map((row) => (
                <li key={row.id} className="crm-row rounded-[16px] px-4 py-3">
                  <p className="break-words text-[13.5px] font-medium text-ovs-crm-text-primary">{row.title}</p>
                  <p className="text-[12px] text-ovs-crm-text-secondary">
                    {[can.manage ? row.employee : null, row.due_on ? `by ${employeeDate(row.due_on)}` : null].filter(Boolean).join(' · ')}
                  </p>
                  {row.metric && (
                    <p className="mt-1 text-[12px] tabular-nums text-ovs-crm-text-secondary">
                      {metrics[row.metric]}: {(row.achieved ?? 0).toLocaleString('en-IN')} of {(row.target ?? 0).toLocaleString('en-IN')} · {row.progress}% · counted automatically
                    </p>
                  )}
                  <div className="mt-2 h-2 overflow-hidden rounded-full bg-[#E4E7F0]">
                    <div className="h-full rounded-full bg-[#2FA96B]" style={{ width: `${row.progress}%` }} />
                  </div>
                  <div className="mt-2 flex flex-wrap items-center gap-2">
                    {!row.metric && (
                    <CrmSelect
                      aria-label={`Progress of ${row.title}`}
                      value={String(row.progress)}
                      onChange={(e) => router.post(`/company/performance/goals/${row.id}/progress`, { progress: e.target.value }, { preserveScroll: true })}
                      className="w-32"
                    >
                      {[...new Set([0, 25, 50, 75, 100, row.progress])]
                        .sort((a, b) => a - b)
                        .map((value) => (
                          <option key={value} value={value}>
                            {value}%
                          </option>
                        ))}
                    </CrmSelect>
                    )}
                    {can.manage && (
                      <CrmButton size="sm" onClick={() => openGoal(row)}>
                        Edit
                      </CrmButton>
                    )}
                    {can.manage && (
                      <CrmButton
                        size="sm"
                        onClick={() =>
                          confirm({
                            title: 'Remove this goal?',
                            description: row.title,
                            confirmLabel: 'Remove',
                            destructive: true,
                            onConfirm: () => router.delete(`/company/performance/goals/${row.id}`, { preserveScroll: true }),
                          })
                        }
                      >
                        Remove
                      </CrmButton>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          )}
        </CrmCard>

        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Reviews</h2>
          {reviews.length === 0 ? (
            <CrmEmpty compact icon={Star} title="No reviews yet" />
          ) : (
            <ul className="space-y-2">
              {reviews.map((row) => (
                <li key={row.id} className="crm-row rounded-[16px] px-4 py-3">
                  <p className="flex flex-wrap items-center justify-between gap-2 text-[13.5px] font-medium text-ovs-crm-text-primary">
                    <span>{[can.manage ? row.employee : null, row.period].filter(Boolean).join(' · ')}</span>
                    <CrmStatusPill tone={row.rating >= 4 ? 'good' : row.rating <= 2 ? 'warn' : 'neutral'}>{row.rating} of 5</CrmStatusPill>
                  </p>
                  {row.strengths && <p className="mt-1 whitespace-pre-line break-words text-[13px] text-ovs-crm-text-secondary">Went well: {row.strengths}</p>}
                  {row.improvements && <p className="mt-1 whitespace-pre-line break-words text-[13px] text-ovs-crm-text-secondary">To improve: {row.improvements}</p>}
                  <div className="mt-2 flex flex-wrap items-center gap-2 text-[12px] text-ovs-crm-text-muted">
                    {row.reviewer && <span>by {row.reviewer}</span>}
                    {can.manage &&
                      (row.shared ? (
                        <CrmStatusPill tone="info">Shared</CrmStatusPill>
                      ) : (
                        <CrmButton
                          size="sm"
                          onClick={() =>
                            confirm({
                              title: 'Share this review?',
                              description: `${row.employee ?? 'The employee'} will be able to read it.`,
                              confirmLabel: 'Share',
                              onConfirm: () => router.post(`/company/performance/reviews/${row.id}/share`, {}, { preserveScroll: true }),
                            })
                          }
                        >
                          Share with them
                        </CrmButton>
                      ))}
                  </div>
                </li>
              ))}
            </ul>
          )}
        </CrmCard>
      </div>

      <CrmModal
        open={adding === 'goal'}
        onClose={() => setAdding(null)}
        title={editingGoal === null ? 'Set a goal' : 'Edit goal'}
        footer={
          <>
            <CrmButton onClick={() => setAdding(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="goal-form" disabled={goal.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form
          id="goal-form"
          onSubmit={(e) => {
            e.preventDefault();
            const options = { preserveScroll: true, onSuccess: done };

            if (editingGoal === null) {
              goal.post('/company/performance/goals', options);
            } else {
              goal.put(`/company/performance/goals/${editingGoal}`, options);
            }
          }}
          className="flex flex-col gap-3.5"
        >
          {editingGoal === null && (
            <CrmFormField label="Person" required>
              {people(goal.data.employee_id, (next) => goal.setData('employee_id', next))}
              <FieldError message={goal.errors.employee_id} />
            </CrmFormField>
          )}
          <CrmFormField label="Goal" required>
            <CrmInput required value={goal.data.title} onChange={(e) => goal.setData('title', e.target.value)} />
            <FieldError message={goal.errors.title} />
          </CrmFormField>
          <CrmFormField label="Count" hint="The app counts these itself.">
            <CrmSelect value={goal.data.metric} onChange={(e) => goal.setData('metric', e.target.value)}>
              {Object.entries(metrics).map(([key, name]) => (
                <option key={key} value={key}>
                  {name}
                </option>
              ))}
              <option value="">Something else (update by hand)</option>
            </CrmSelect>
          </CrmFormField>
          {goal.data.metric && (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <CrmFormField label="Target" required>
                <CrmInput type="number" min={1} step={1} required value={goal.data.target} onChange={(e) => goal.setData('target', e.target.value)} />
                <FieldError message={goal.errors.target} />
              </CrmFormField>
              <CrmFormField label="Count from" required>
                <CrmInput type="date" required value={goal.data.starts_on} onChange={(e) => goal.setData('starts_on', e.target.value)} />
                <FieldError message={goal.errors.starts_on} />
              </CrmFormField>
            </div>
          )}
          <CrmFormField label="By when">
            <CrmInput type="date" value={goal.data.due_on} onChange={(e) => goal.setData('due_on', e.target.value)} />
            <FieldError message={goal.errors.due_on} />
          </CrmFormField>
        </form>
      </CrmModal>

      <CrmModal
        open={adding === 'review'}
        onClose={() => setAdding(null)}
        title="Write a review"
        footer={
          <>
            <CrmButton onClick={() => setAdding(null)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="review-form" disabled={review.processing}>
              Save
            </CrmButton>
          </>
        }
      >
        <form
          id="review-form"
          onSubmit={(e) => {
            e.preventDefault();
            review.post('/company/performance/reviews', { preserveScroll: true, onSuccess: done });
          }}
          className="flex flex-col gap-3.5"
        >
          <CrmFormField label="Person" required>
            {people(review.data.employee_id, (next) => review.setData('employee_id', next))}
            <FieldError message={review.errors.employee_id} />
          </CrmFormField>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Period" required>
              <CrmInput required placeholder="Apr–Sep 2026" value={review.data.period} onChange={(e) => review.setData('period', e.target.value)} />
              <FieldError message={review.errors.period} />
            </CrmFormField>
            <CrmFormField label="Rating (5 is best)" required>
              <CrmSelect value={review.data.rating} onChange={(e) => review.setData('rating', e.target.value)}>
                {[5, 4, 3, 2, 1].map((value) => (
                  <option key={value} value={value}>
                    {value}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
          </div>
          <CrmFormField label="What went well">
            <CrmTextarea rows={3} value={review.data.strengths} onChange={(e) => review.setData('strengths', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="What to improve">
            <CrmTextarea rows={3} value={review.data.improvements} onChange={(e) => review.setData('improvements', e.target.value)} />
          </CrmFormField>
        </form>
      </CrmModal>
      {dialog}
    </PeopleShell>
  );
}
