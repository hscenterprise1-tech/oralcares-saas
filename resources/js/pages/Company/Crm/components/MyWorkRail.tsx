import React from 'react';
import { Link } from '@inertiajs/react';
import {
  Calendar,
  CheckCircle2,
  Clock,
  FileText,
  Hourglass,
  LucideIcon,
  Mail,
  PhoneCall,
  Plus,
  Video,
  X,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { inkOf } from '@/pages/Company/design';

/**
 * The right-hand rail of My Work: the person's own tasks and what is coming up.
 *
 * Both were full-width white cards with two stacked dropdowns above the list;
 * here they are compact, colour-coded by kind, and sit beside the queue instead
 * of under it, so the page reads as "what do I do now" on the left and "what
 * is on my list" on the right.
 */

export interface RailTask {
  id: number;
  title: string;
  type: string;
  priority: string;
  due_label: string;
  is_overdue: boolean;
  is_due_today: boolean;
}

export interface RailUpcoming {
  kind: string;
  title: string;
  lead_id: number | null;
  date_label: string;
  time_label?: string;
  is_today: boolean;
}

const TYPE_STYLE: Record<string, { label: string; icon: LucideIcon; hue: string }> = {
  call: { label: 'Call', icon: PhoneCall, hue: '#235496' },
  email: { label: 'Email', icon: Mail, hue: '#235496' },
  demo: { label: 'Demo', icon: Video, hue: '#235496' },
  follow_up: { label: 'Follow-up', icon: PhoneCall, hue: '#D6364B' },
  to_do: { label: 'To-do', icon: CheckCircle2, hue: '#2AA79B' },
};

const PRIORITY_HUE: Record<string, string> = { high: '#D6364B', medium: '#E0A02E', low: '#9AA3B5' };

const KIND_FILTERS: Array<[string, string]> = [
  ['all', 'All'],
  ['call', 'Call'],
  ['follow_up', 'Follow-up'],
  ['email', 'Email'],
  ['demo', 'Demo'],
  ['to_do', 'To-do'],
];

const UPCOMING_STYLE: Record<string, { label: string; icon: LucideIcon; hue: string }> = {
  demo: { label: 'Demo', icon: Video, hue: '#235496' },
  followup: { label: 'Follow-up', icon: PhoneCall, hue: '#D6364B' },
  task: { label: 'Task', icon: CheckCircle2, hue: '#2AA79B' },
  trial_deadline: { label: 'Trial ends', icon: Hourglass, hue: '#E0A02E' },
  quotation_expiry: { label: 'Quotation expires', icon: FileText, hue: '#235496' },
};

const FALLBACK = { label: 'Item', icon: Clock, hue: '#6B7488' };

export function MyTasksCard({
  tasks,
  visibleTasks,
  taskType,
  onTaskType,
  taskPriority,
  onTaskPriority,
  onNew,
  onEdit,
}: {
  tasks: RailTask[];
  visibleTasks: RailTask[];
  taskType: string;
  onTaskType: (value: string) => void;
  taskPriority: string;
  onTaskPriority: (value: string) => void;
  onNew?: () => void;
  onEdit: (task: RailTask) => void;
}) {
  const overdue = tasks.filter((task) => task.is_overdue).length;
  const filtered = taskType !== 'all' || taskPriority !== 'all';

  return (
    <section className="rounded-[28px] border border-ovs-crm-border bg-white crm-surface p-4 sm:p-5">
      <div className="flex items-start justify-between gap-3">
        <div>
          <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">My tasks</h2>
          <p className="text-[12px] text-ovs-crm-text-secondary">
            {tasks.length === 0
              ? 'Nothing open'
              : `${tasks.length} open${overdue > 0 ? ` · ${overdue} overdue` : ''}`}
          </p>
        </div>
        {onNew && (
          <button
            type="button"
            onClick={onNew}
            className="inline-flex items-center gap-1 rounded-full bg-ovs-crm-ink px-3 py-1.5 text-[12px] font-semibold text-white hover:opacity-90"
          >
            <Plus className="h-3.5 w-3.5" aria-hidden />
            New
          </button>
        )}
      </div>

      {tasks.length > 0 && (
        <div className="mt-3 flex flex-wrap items-center gap-1.5">
          {KIND_FILTERS.map(([value, label]) => (
            <button
              key={value}
              type="button"
              onClick={() => onTaskType(value)}
              aria-pressed={taskType === value}
              className={cn(
                'rounded-full border px-2.5 py-1 text-[11.5px] font-medium transition-colors',
                taskType === value
                  ? 'border-ovs-crm-ink bg-ovs-crm-ink text-white'
                  : 'border-ovs-crm-border text-ovs-crm-text-secondary hover:bg-ovs-crm-surface-muted',
              )}
            >
              {label}
            </button>
          ))}
          <select
            value={taskPriority}
            onChange={(event) => onTaskPriority(event.target.value)}
            aria-label="Filter tasks by priority"
            className="rounded-full border border-ovs-crm-border bg-white px-2.5 py-1 text-[11.5px] font-medium text-ovs-crm-text-secondary"
          >
            <option value="all">Any priority</option>
            <option value="high">High</option>
            <option value="medium">Medium</option>
            <option value="low">Low</option>
          </select>
          {filtered && (
            <button
              type="button"
              onClick={() => {
                onTaskType('all');
                onTaskPriority('all');
              }}
              className="inline-flex items-center gap-0.5 text-[11.5px] text-ovs-crm-text-muted hover:text-ovs-crm-text-primary"
            >
              <X className="h-3 w-3" aria-hidden />
              Clear
            </button>
          )}
        </div>
      )}

      {tasks.length === 0 ? (
        <p className="mt-4 rounded-2xl bg-ovs-crm-surface-muted px-4 py-5 text-center text-[12.5px] text-ovs-crm-text-secondary">
          Nothing on your list. Add a task, or schedule a follow-up against a deal.
        </p>
      ) : visibleTasks.length === 0 ? (
        <p className="mt-4 text-[12.5px] text-ovs-crm-text-secondary">No open task matches that filter.</p>
      ) : (
        <ul className="mt-3 space-y-1">
          {visibleTasks.map((task) => {
            const style = TYPE_STYLE[task.type] ?? TYPE_STYLE.to_do;
            const dueHue = task.is_overdue ? '#D6364B' : task.is_due_today ? '#C98515' : '#6B7488';

            return (
              <li key={task.id}>
                <button
                  type="button"
                  onClick={() => onEdit(task)}
                  className="group flex w-full items-center gap-3 rounded-2xl px-2 py-2 text-left transition-colors hover:bg-ovs-crm-surface-muted"
                >
                  <span
                    className="grid h-9 w-9 shrink-0 place-items-center rounded-xl"
                    style={{ backgroundColor: `${style.hue}1A`, color: style.hue }}
                  >
                    <style.icon className="h-4 w-4" aria-hidden />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="line-clamp-2 block text-[13px] font-medium text-ovs-crm-text-primary">{task.title}</span>
                    <span className="flex items-center gap-1.5 text-[11.5px] text-ovs-crm-text-secondary">
                      <span
                        className="h-1.5 w-1.5 rounded-full"
                        style={{ backgroundColor: PRIORITY_HUE[task.priority] ?? PRIORITY_HUE.low }}
                        aria-hidden
                      />
                      {style.label}
                      <span className="sr-only"> priority {task.priority}</span>
                    </span>
                  </span>
                  <span
                    className="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                    style={{ backgroundColor: `${dueHue}1A`, color: inkOf(dueHue) }}
                  >
                    {task.is_overdue ? 'Overdue' : task.is_due_today ? 'Today' : task.due_label}
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}

export function UpcomingCard({ items }: { items: RailUpcoming[] }) {
  if (items.length === 0) {
    return null;
  }

  return (
    <section className="rounded-[28px] border border-ovs-crm-border bg-white crm-surface p-4 sm:p-5">
      <div className="flex items-center gap-2">
        <span className="grid h-7 w-7 place-items-center rounded-full bg-[#2354961A] text-[#235496]">
          <Calendar className="h-3.5 w-3.5" aria-hidden />
        </span>
        <h2 className="text-[15px] font-semibold text-ovs-crm-text-primary">Coming up</h2>
      </div>

      <ul className="mt-3 space-y-1">
        {items.slice(0, 8).map((item, index) => {
          const style = UPCOMING_STYLE[item.kind] ?? FALLBACK;
          const content = (
            <>
              <span
                className="grid h-9 w-9 shrink-0 place-items-center rounded-xl"
                style={{ backgroundColor: `${style.hue}1A`, color: style.hue }}
              >
                <style.icon className="h-4 w-4" aria-hidden />
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium text-ovs-crm-text-primary">{item.title}</span>
                <span className="block text-[11.5px] text-ovs-crm-text-secondary">{style.label}</span>
              </span>
              <span className="shrink-0 text-right text-[11.5px] tabular-nums">
                <span className={cn('block', item.is_today ? 'font-semibold text-ovs-crm-text-primary' : 'text-ovs-crm-text-secondary')}>
                  {item.is_today ? 'Today' : item.date_label}
                </span>
                {item.time_label ? <span className="block text-ovs-crm-text-muted">{item.time_label}</span> : null}
              </span>
            </>
          );
          const className = 'flex items-center gap-3 rounded-2xl px-2 py-2 transition-colors hover:bg-ovs-crm-surface-muted';

          return (
            <li key={`${item.kind}-${index}`}>
              {item.lead_id ? (
                <Link href={`/company/crm/leads/${item.lead_id}`} className={className}>
                  {content}
                </Link>
              ) : (
                <div className={className}>{content}</div>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}
