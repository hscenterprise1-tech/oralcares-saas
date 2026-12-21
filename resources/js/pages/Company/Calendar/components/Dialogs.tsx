import React from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowUpRight, Check, Video } from 'lucide-react';
import { CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmTextarea } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { KINDS, longDay, planLabel, styleOf, timeOf, type CalendarEvent } from '../calendar';
import { EventDetail, KindTile, OwnerBadge, completeTask } from './EventCard';

export function EventDialog({ event, today, onClose }: { event: CalendarEvent | null; today: string; onClose: () => void }) {
  if (!event) return null;

  return (
    <CrmModal
      open
      size="sm"
      onClose={onClose}
      title={KINDS[event.kind].one}
      description={longDay(event.at)}
      footer={
        <>
          <CrmButton onClick={onClose}>Close</CrmButton>
          {event.href && (
            <CrmButton icon={ArrowUpRight} onClick={() => router.visit(event.href as string)}>Open</CrmButton>
          )}
          {event.join_url && (
            <CrmButton icon={Video} href={event.join_url} external target="_blank">Join call</CrmButton>
          )}
          {event.complete_url && (
            <CrmButton tone="primary" icon={Check} onClick={() => completeTask(event.complete_url as string, onClose)}>Mark done</CrmButton>
          )}
        </>
      }
    >
      <EventDetail event={event} today={today} />
    </CrmModal>
  );
}

/** Everything on one day, a kind at a time, for a day too full to write out on the page. Pressing a line opens that entry. */
export function DayListDialog({
  day,
  events,
  today,
  onOpen,
  onClose,
}: {
  day: string | null;
  events: CalendarEvent[];
  today: string;
  onOpen: (event: CalendarEvent) => void;
  onClose: () => void;
}) {
  if (!day) return null;

  const kinds = Array.from(new Set(events.map((event) => event.kind)));

  return (
    <CrmModal
      open
      size="md"
      onClose={onClose}
      title={longDay(day)}
      description={planLabel(events.length, day, today)}
    >
      <div className="space-y-4">
        {kinds.map((kind) => {
          const members = events.filter((event) => event.kind === kind);

          return (
            <section key={kind} aria-label={KINDS[kind].label}>
              <h3 className="mb-1.5 flex items-center justify-between text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-secondary">
                {KINDS[kind].label}
                <span className="tabular-nums">{members.length}</span>
              </h3>
              <ul className="space-y-1.5">
                {members.map((event) => {
                  const style = styleOf(event);

                  return (
                    <li key={event.id}>
                      <button
                        type="button"
                        onClick={() => {
                          onClose();
                          onOpen(event);
                        }}
                        className={cn(
                          'flex w-full min-w-0 items-center gap-3 rounded-[16px] p-2.5 text-left transition hover:-translate-y-px focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
                          event.done && 'opacity-60',
                        )}
                        style={{ background: `linear-gradient(100deg, ${style.soft}, #FFFFFF 95%)` }}
                      >
                        <KindTile event={event} small />
                        <span className="min-w-0 flex-1">
                          <span className="block text-[11px] font-semibold leading-[15px]" style={{ color: style.ink }}>{timeOf(event)}</span>
                          <span className={cn('block break-words text-[13px] font-semibold leading-[18px] text-ovs-crm-text-primary', event.done && 'line-through')}>{event.title}</span>
                        </span>
                        {event.owner && <OwnerBadge name={event.owner.name} />}
                      </button>
                    </li>
                  );
                })}
              </ul>
            </section>
          );
        })}
      </div>
    </CrmModal>
  );
}

/** Mounted only while open, so each opening starts from the day it was asked for. */
export function AddTaskDialog({
  day,
  me,
  assignees,
  onClose,
}: {
  day: string;
  me: number;
  assignees: { id: number; name: string }[];
  onClose: () => void;
}) {
  const form = useForm({
    title: '',
    date: day,
    time: '',
    type: 'to_do',
    priority: 'medium',
    assigned_user_id: String(me),
    description: '',
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    form.transform(({ date, time, assigned_user_id, ...rest }) => ({
      ...rest,
      status: 'pending',
      /* Midnight is how a task with a day and no time is kept. */
      due_at: `${date} ${time || '00:00'}`,
      assigned_user_id: Number(assigned_user_id),
    }));
    form.post('/company/crm/tasks', { preserveScroll: true, preserveState: true, onSuccess: onClose });
  };

  const errors = form.errors as Record<string, string | undefined>;

  return (
    <CrmModal
      open
      onClose={onClose}
      title="Add a task"
      description="It appears on the calendar and in My Work."
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="calendar-task-form" loading={form.processing}>Add task</CrmButton>
        </>
      }
    >
      <form id="calendar-task-form" onSubmit={submit} className="flex flex-col gap-3.5">
        <CrmFormField label="What needs doing" required error={errors.title}>
          <CrmInput required maxLength={255} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
        </CrmFormField>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <CrmFormField label="Date" required error={errors.due_at}>
            <CrmInput type="date" required value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="Time" hint="Leave empty for any time that day">
            <CrmInput type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="Kind" error={errors.type}>
            <CrmSelect value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
              <option value="to_do">To do</option>
              <option value="call">Call</option>
              <option value="email">Email</option>
              <option value="follow_up">Follow-up</option>
              <option value="demo">Demo preparation</option>
            </CrmSelect>
          </CrmFormField>
          <CrmFormField label="Priority" error={errors.priority}>
            <CrmSelect value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
              <option value="critical">Critical</option>
            </CrmSelect>
          </CrmFormField>
        </div>

        {assignees.length > 1 && (
          <CrmFormField label="Give it to" error={errors.assigned_user_id ?? errors.taskable_id}>
            <CrmSelect value={form.data.assigned_user_id} onChange={(e) => form.setData('assigned_user_id', e.target.value)}>
              {assignees.map((person) => (
                <option key={person.id} value={String(person.id)}>
                  {person.id === me ? `${person.name} (me)` : person.name}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        )}

        <CrmFormField label="Notes" error={errors.description}>
          <CrmTextarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
        </CrmFormField>
      </form>
    </CrmModal>
  );
}

export function AddHolidayDialog({ day, onClose }: { day: string; onClose: () => void }) {
  const form = useForm({ holiday_date: day, name: '', description: '', optional: '0' });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    form.transform(({ optional, ...rest }) => ({ ...rest, description: rest.description || null, is_optional: optional === '1' }));
    form.post('/company/people/working-calendar/holidays', { preserveScroll: true, preserveState: true, onSuccess: onClose });
  };

  return (
    <CrmModal
      open
      onClose={onClose}
      title="Add a holiday"
      description="Everyone sees it on their calendar, and attendance reads it as a non-working day."
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="calendar-holiday-form" loading={form.processing}>Add holiday</CrmButton>
        </>
      }
    >
      <form id="calendar-holiday-form" onSubmit={submit} className="flex flex-col gap-3.5">
        <CrmFormField label="Name" required error={form.errors.name}>
          <CrmInput required maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
        </CrmFormField>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <CrmFormField label="Date" required error={form.errors.holiday_date}>
            <CrmInput type="date" required value={form.data.holiday_date} onChange={(e) => form.setData('holiday_date', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="Kind" required>
            <CrmSelect value={form.data.optional} onChange={(e) => form.setData('optional', e.target.value)}>
              <option value="0">Company closed</option>
              <option value="1">Optional</option>
            </CrmSelect>
          </CrmFormField>
        </div>
        <CrmFormField label="Description" error={form.errors.description}>
          <CrmInput maxLength={255} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
        </CrmFormField>
      </form>
    </CrmModal>
  );
}
