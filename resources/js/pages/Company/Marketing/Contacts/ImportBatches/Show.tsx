import React from 'react';
import { Link, router } from '@inertiajs/react';
import { MarketingShell } from '../../components/MarketingShell';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmProgress,
  CrmFacts,
  CrmNotice,
  CrmEmpty,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  CrmPagination,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { FileSpreadsheet, Users } from 'lucide-react';
import type {
  MarketingContact,
  MarketingContactImport,
  ImportBatchStatusSummary,
} from '../types';
import { LIFECYCLE, lifecycleOf, batchLabel } from '../lifecycle';

/**
 * One import batch, from upload to outcome.
 *
 * The page answers one question: "I uploaded a thousand contacts. What
 * happened to all of them?" So it is two ladders read top to bottom — what the
 * file did on the way in, then where those contacts stand now — and each of the
 * second ladder's rows opens the contacts list filtered to it.
 *
 * The two ladders deliberately do not add up to the same number, and the page
 * says why: only the rows that *became* contacts have a marketing state, so
 * duplicates and invalid rows are counted on the way in and never again.
 */

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface ShowProps {
  import: MarketingContactImport;
  statusSummary: ImportBatchStatusSummary;
  contacts: PaginatedData<MarketingContact>;
}

const BATCH_TONE: Record<string, CrmStatusTone> = {
  pending: 'neutral',
  processing: 'warn',
  completed: 'good',
  failed: 'bad',
};

const fullDate = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? '—'
    : d.toLocaleString('en-IN', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
      });
};

export default function ImportBatchShow({
  import: batch,
  statusSummary,
  contacts,
}: ShowProps) {
  /* What the file did on the way in. */
  const intake = [
    {
      label: 'Became contacts',
      count: batch.imported_count,
      hue: '#2FA96B',
      caption: 'New people added to the database',
    },
    {
      label: 'Already on the list',
      count: batch.duplicate_count,
      hue: '#E0B21E',
      caption: 'Matched an existing contact and were skipped',
    },
    {
      label: 'Could not be read',
      count: batch.invalid_count,
      hue: '#EF5B39',
      caption: 'Missing a name or a usable phone number',
    },
  ];

  /* Where those contacts stand now. */
  const lifecycleRows = LIFECYCLE.map((stage) => ({
    ...stage,
    count: statusSummary[stage.key as keyof ImportBatchStatusSummary] ?? 0,
  })).filter((row) => row.count > 0 || row.key === 'never_contacted');

  const contacted = statusSummary.total - statusSummary.never_contacted;

  return (
    <MarketingShell title={batchLabel(batch)}>
      <CrmPageHead
        eyebrow="Marketing"
        title={batchLabel(batch)}
        back={{ href: '/company/marketing/contacts/import', label: 'Import batches' }}
        stats={
          <>
            <CrmPageStat
              icon={Users}
              value={batch.imported_count.toLocaleString('en-IN')}
              chip={
                batch.duplicate_count + batch.invalid_count > 0
                  ? `${batch.duplicate_count + batch.invalid_count} skipped`
                  : undefined
              }
              chipHue="#E0B21E"
              caption={`Of ${batch.total_rows.toLocaleString('en-IN')} rows in the file`}
            />
            <CrmPageStat
              icon={FileSpreadsheet}
              value={contacted.toLocaleString('en-IN')}
              caption="Have been messaged at least once"
            />
          </>
        }
        actions={
          <>
            <CrmButton
              tone="primary"
              icon={Users}
              href={`/company/marketing/contacts?import_batch=${batch.id}`}
            >
              Open in contacts
            </CrmButton>
          </>
        }
      />

      {batch.status === 'failed' && batch.error_message && (
        <CrmNotice tone="bad" className="crm-rise mb-4" title="This import failed">
          {batch.error_message}
        </CrmNotice>
      )}

      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        {/* ═══ What the file did ════════════════════════════════════════ */}
        <CrmSection
          step={0}
          className="lg:col-span-5"
          icon={FileSpreadsheet}
          hue="#7C6FE0"
          title="Rows in the file"
          description={batch.original_filename || 'No file name recorded'}
        >
          <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
            <p className="text-[48px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary sm:text-[56px]">
              {batch.total_rows.toLocaleString('en-IN')}
              <span className="ml-2 text-[17px] tracking-[-0.01em] text-ovs-crm-text-muted">rows</span>
            </p>
            <CrmStatusPill tone={BATCH_TONE[batch.status] ?? 'neutral'}>
              {batch.status === 'completed' ? 'Done' : batch.status}
            </CrmStatusPill>
          </div>

          <div className="space-y-2">
            {intake.map((row) => (
              <CrmProgress
                key={row.label}
                label={row.label}
                hint={row.caption}
                value={row.count}
                display={row.count.toLocaleString('en-IN')}
                max={Math.max(batch.total_rows, 1)}
                hue={row.hue}
              />
            ))}
          </div>

          <CrmFacts
            className="mt-3 !grid-cols-2"
            items={[
              { label: 'Uploaded', value: fullDate(batch.created_at), hue: '#2F6BE4' },
              { label: 'By', value: batch.creator?.name ?? '—', hue: '#2A9DB0' },
              ...(batch.completed_at ? [{ label: 'Finished', value: fullDate(batch.completed_at), hue: '#1F9D66', wide: true }] : []),
            ]}
          />
        </CrmSection>

        {/* ═══ Where those contacts stand now ═══════════════════════════ */}
        <CrmSection
          step={1}
          className="lg:col-span-7"
          icon={Users}
          hue="#2F6BE4"
          title="Still to reach"
          description={
            statusSummary.never_contacted === 0
              ? 'Everyone this file brought in has been messaged'
              : `Of the ${statusSummary.total.toLocaleString('en-IN')} contacts this file added`
          }
        >
          <p className="mb-4 text-[48px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary sm:text-[56px]">
            {statusSummary.never_contacted.toLocaleString('en-IN')}
            <span className="ml-2 text-[17px] tracking-[-0.01em] text-ovs-crm-text-muted">not messaged yet</span>
          </p>

          <div className="space-y-2">
            {lifecycleRows.map((row) => (
              <Link
                key={row.key}
                href={`/company/marketing/contacts?import_batch=${batch.id}&status=${row.key}`}
                className="crm-lift block rounded-[18px] hover:shadow-ovs-crmCard"
              >
                <CrmProgress
                  label={row.label}
                  hint={row.caption}
                  value={row.count}
                  display={row.count.toLocaleString('en-IN')}
                  max={Math.max(statusSummary.total, 1)}
                  hue={row.hue}
                />
              </Link>
            ))}
          </div>

          {/*
            * Said plainly, because the two figures above genuinely differ and
            * the difference looks like an error otherwise.
            */}
          {batch.imported_count !== batch.total_rows && (
            <p className="mt-3 rounded-[16px] bg-white px-3 py-2.5 text-[12px] leading-[18px] text-ovs-crm-text-secondary ring-1 ring-ovs-crm-border/60">
              These {statusSummary.total.toLocaleString('en-IN')} are the contacts this file
              created. The {(batch.duplicate_count + batch.invalid_count).toLocaleString('en-IN')}{' '}
              rows it skipped have no marketing state of their own — a duplicate row was already
              somebody else&rsquo;s contact, and stays attributed to the batch that first added them.
            </p>
          )}
        </CrmSection>
      </div>

      {/* ═══ The contacts themselves ════════════════════════════════════ */}
      <CrmSection
        step={2}
        icon={Users}
        hue="#2A9DB0"
        title="Contacts from this file"
        description={`${contacts.total.toLocaleString('en-IN')} contact${contacts.total === 1 ? '' : 's'}`}
      >
        {contacts.data.length === 0 ? (
          <CrmEmpty icon={Users} title="No new contacts" description="This batch created no contacts — every row was a duplicate or could not be read." />
        ) : (
          <div className="-mx-2.5">
            {contacts.data.map((contact) => {
              const stage = lifecycleOf(contact);
              const place = [contact.area, contact.city, contact.state].filter(Boolean).join(', ');

              return (
                <div
                  key={contact.id}
                  role="button"
                  tabIndex={0}
                  onClick={() => router.visit(`/company/marketing/contacts/${contact.id}`)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault();
                      router.visit(`/company/marketing/contacts/${contact.id}`);
                    }
                  }}
                  className="flex cursor-pointer items-center gap-4 crm-row mt-1.5 rounded-[18px] px-3 py-3 transition-shadow first:mt-0 hover:shadow-ovs-crmCard focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20"
                >
                  <CrmAvatar name={contact.name} size="sm" />

                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[13px] font-medium text-ovs-crm-text-primary">
                      {contact.name}
                    </p>
                    <p className="truncate text-[11.5px] text-ovs-crm-text-muted">
                      {[contact.organization, place].filter(Boolean).join(' · ') || contact.phone}
                    </p>
                  </div>

                  <span className="hidden w-32 shrink-0 text-right text-[11.5px] tabular-nums text-ovs-crm-text-muted sm:block">
                    {contact.phone}
                  </span>

                  <span className="flex w-32 shrink-0 justify-end">
                    <CrmStatusPill tone={stage.tone}>{stage.label}</CrmStatusPill>
                  </span>
                </div>
              );
            })}
          </div>
        )}

        <CrmPagination
          links={contacts.links}
          from={contacts.from}
          to={contacts.to}
          total={contacts.total}
          className="mt-4"
        />
      </CrmSection>
    </MarketingShell>
  );
}
