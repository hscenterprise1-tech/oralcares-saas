import React from 'react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

export interface BestTimes {
  ready: boolean;
  delivered: number;
  hours: { hour: number; delivered: number; read: number; replied: number; read_rate: number }[];
  weekdays: { day: string; delivered: number; read: number; replied: number; read_rate: number }[];
  best_hour: number | null;
  best_weekday: string | null;
  average_read_rate: number | null;
}

const hourLabel = (h: number) => {
  const suffix = h >= 12 ? 'pm' : 'am';

  return `${h % 12 === 0 ? 12 : h % 12} ${suffix}`;
};

/**
 * When the people you message actually read them: the share of delivered
 * messages that were read, by the hour they were sent.
 *
 * It says nothing until there is enough to say — the heading and chart stay, with
 * a plain note of how much more is needed, rather than naming a "best time" from
 * a handful of messages.
 */
export function BestTimeCard({ data }: { data: BestTimes }) {
  const bestHour = data.best_hour;
  const average = data.average_read_rate;
  const best = bestHour !== null ? data.hours[bestHour] : null;

  return (
    <div>
      {data.ready && bestHour !== null && best ? (
        <p className="mb-4 text-[13px] leading-relaxed text-ovs-crm-text-secondary">
          Messages sent around <span className="font-semibold text-ovs-crm-text-primary">{hourLabel(bestHour)}</span> are read{' '}
          <span className="font-semibold text-ovs-crm-text-primary">{Math.round(best.read_rate)}%</span> of the time
          {average !== null && <> (your average is {Math.round(average)}%)</>}
          {data.best_weekday && (
            <>
              ; <span className="font-semibold text-ovs-crm-text-primary">{data.best_weekday}</span> is your strongest day
            </>
          )}
          .
        </p>
      ) : (
        <p className="mb-4 text-[13px] leading-relaxed text-ovs-crm-text-muted">
          Not enough yet to name a best time — {Math.max(0, 50 - data.delivered)} more delivered message
          {50 - data.delivered === 1 ? '' : 's'} are needed so that a quiet hour is not mistaken for a good one.
        </p>
      )}

      <div className="h-[170px] w-full">
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={data.hours} margin={{ top: 4, right: 4, left: 0, bottom: 0 }}>
            <CartesianGrid vertical={false} stroke="#E7EAF0" strokeDasharray="3 4" />
            <XAxis
              dataKey="hour"
              tickFormatter={(h) => (h % 3 === 0 ? hourLabel(h) : '')}
              interval={0}
              tickLine={false}
              axisLine={false}
              tick={{ fontSize: 10.5, fill: '#7A8499' }}
            />
            <YAxis tickFormatter={(v) => `${v}%`} domain={[0, 100]} tickLine={false} axisLine={false} width={38} tick={{ fontSize: 10.5, fill: '#7A8499' }} />
            <Tooltip
              cursor={{ fill: 'rgba(124,111,224,0.08)' }}
              formatter={(value, _name, item) => [`${value}% read of ${item.payload.delivered} delivered`, 'Read rate']}
              labelFormatter={(h) => `Sent around ${hourLabel(Number(h))}`}
              contentStyle={{ borderRadius: 14, border: '1px solid #E7EAF0', fontSize: 12 }}
            />
            <Bar dataKey="read_rate" fill="#7C6FE0" radius={[4, 4, 0, 0]} maxBarSize={18} />
          </BarChart>
        </ResponsiveContainer>
      </div>
    </div>
  );
}
