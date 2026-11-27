import React, { useState } from 'react';
import { Bar, CartesianGrid, ComposedChart, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { cn } from '@/lib/utils';

export interface ActivityPoint {
  date: string;
  sent: number;
  delivered: number;
  read: number;
  replied: number;
}

type SeriesKey = 'sent' | 'delivered' | 'read' | 'replied';

const SERIES: { key: SeriesKey; label: string; hue: string }[] = [
  { key: 'sent', label: 'Sent', hue: '#2F6BE4' },
  { key: 'delivered', label: 'Delivered', hue: '#3E93A3' },
  { key: 'read', label: 'Read', hue: '#7C6FE0' },
  { key: 'replied', label: 'Replied', hue: '#2FA96B' },
];

const shortDay = (iso: string) =>
  new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });

/**
 * Messages per day: sent, delivered, read and replied on one chart.
 *
 * Each series has a chip above it that switches the line on and off, with its
 * total beside it, so the chart doubles as the legend and the summary. "Sent"
 * is the filled shape the others sit inside, because delivered, read and
 * replied are all subsets of it and read better as lines drawn over it.
 */
export function ActivityChart({ data, className }: { data: ActivityPoint[]; className?: string }) {
  const [hidden, setHidden] = useState<Set<SeriesKey>>(new Set());

  /* Sent stays a bar at zero; the lines get null so they skip empty days. */
  const plotted = data.map((point) => ({
    ...point,
    delivered: point.delivered || null,
    read: point.read || null,
    replied: point.replied || null,
  }));

  const totals = SERIES.reduce(
    (acc, s) => ({ ...acc, [s.key]: data.reduce((sum, point) => sum + point[s.key], 0) }),
    {} as Record<SeriesKey, number>
  );

  const toggle = (key: SeriesKey) =>
    setHidden((prev) => {
      const next = new Set(prev);
      next.has(key) ? next.delete(key) : next.add(key);

      return next;
    });

  return (
    <div className={className}>
      <div className="mb-4 flex flex-wrap gap-2">
        {SERIES.map((s) => {
          const off = hidden.has(s.key);

          return (
            <button
              key={s.key}
              type="button"
              onClick={() => toggle(s.key)}
              aria-pressed={!off}
              className={cn(
                'inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-[12px] font-medium transition-colors',
                off
                  ? 'border-ovs-crm-border-soft bg-white text-ovs-crm-text-muted'
                  : 'border-transparent bg-ovs-crm-surface-inset text-ovs-crm-text-primary'
              )}
            >
              <span
                className="h-2 w-2 rounded-full"
                style={{ backgroundColor: off ? '#C9CDD6' : s.hue }}
                aria-hidden="true"
              />
              {s.label}
              <span className="tabular-nums text-ovs-crm-text-secondary">{totals[s.key].toLocaleString('en-IN')}</span>
            </button>
          );
        })}
      </div>

      <div className="h-[260px] w-full">
        <ResponsiveContainer width="100%" height="100%">
          <ComposedChart data={plotted} margin={{ top: 6, right: 8, left: -18, bottom: 0 }}>
            <CartesianGrid vertical={false} stroke="#E7EAF0" strokeDasharray="3 4" />
            <XAxis
              dataKey="date"
              tickFormatter={shortDay}
              tickLine={false}
              axisLine={false}
              minTickGap={28}
              tick={{ fontSize: 11, fill: '#7A8499' }}
            />
            <YAxis
              allowDecimals={false}
              tickLine={false}
              axisLine={false}
              width={44}
              tick={{ fontSize: 11, fill: '#7A8499' }}
            />
            <Tooltip
              cursor={{ stroke: '#C9CDD6', strokeDasharray: '3 4' }}
              labelFormatter={(label) => shortDay(String(label))}
              contentStyle={{
                borderRadius: 14,
                border: '1px solid #E7EAF0',
                boxShadow: '0 8px 24px -12px rgba(15,23,42,0.25)',
                fontSize: 12,
              }}
            />
            {!hidden.has('sent') && (
              <Bar dataKey="sent" name="Sent" fill="#2F6BE4" fillOpacity={0.22} radius={[6, 6, 0, 0]} maxBarSize={28} />
            )}
            {/*
              * Lines join only the days something happened (a zero is a gap, not a
              * value): a campaign goes out on a handful of days, and a line that
              * dropped to zero between them drew a row of spikes.
              */}
            {SERIES.filter((s) => s.key !== 'sent' && !hidden.has(s.key)).map((s) => (
              <Line
                key={s.key}
                type="monotone"
                dataKey={s.key}
                name={s.label}
                stroke={s.hue}
                strokeWidth={2}
                connectNulls
                dot={{ r: 3, strokeWidth: 0, fill: s.hue }}
                activeDot={{ r: 5 }}
              />
            ))}
          </ComposedChart>
        </ResponsiveContainer>
      </div>
    </div>
  );
}
