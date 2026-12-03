import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { usePermissions } from '@/hooks/usePermissions';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmStatusPill,
  CrmCardIcon,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmPagination,
  CrmTable,
  CrmIconTile,
  type CrmColumn,
  useCrmConfirm,
} from '@/pages/Company/design';
import { Copy, Layers, Plus, Search, Target, Trash2 } from 'lucide-react';
import { describeRules } from './rules';
import type { SegmentListItem } from './types';

/**
 * Segments — reusable targeting definitions.
 *
 * Deliberately not another Contacts list. Contacts is where someone works a
 * list of people; this is where someone names a slice of it once so a
 * campaign can point at it again next month. Each row answers three
 * questions and nothing more: what does this target, how many people match
 * right now, and has it actually been used — the count and the chips come
 * straight from the same rules Contacts itself filters by, so there is no
 * second definition of "matches" to keep in sync with the first.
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

interface IndexProps {
  audiences: PaginatedData<SegmentListItem>;
  filters: {
    search: string;
    status: string;
  };
  metrics: {
    total_audiences: number;
    active_audiences: number;
  };
}

const relativeDay = (iso: string | null): string => {
  if (!iso) return '';
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000);

  if (days <= 0) return 'today';
  if (days === 1) return 'yesterday';
  if (days < 30) return `${days} days ago`;

  return new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

export default function AudiencesIndex({
  audiences,
  filters,
  metrics = { total_audiences: 0, active_audiences: 0 },
}: IndexProps) {
  const [search, setSearch] = useState(filters.search || '');
  const [status, setStatus] = useState(filters.status || 'all');
  const { confirm, dialog: confirmDialog } = useCrmConfirm();
  const mayManage = usePermissions().hasPermission('manage-marketing-contacts');

  const applyFilters = (next: { search?: string; status?: string }) => {
    router.get(
      '/company/marketing/audiences',
      {
        search: next.search !== undefined ? next.search : search,
        status: next.status !== undefined ? next.status : status,
      },
      { preserveState: true, preserveScroll: true }
    );
  };

  const openSegment = (id: number) => router.visit(`/company/marketing/audiences/${id}`);

  const handleDuplicate = (id: number, name: string) => {
    confirm({
      title: `Duplicate "${name}"?`,
      description: 'A copy is created with the same rules, paused, so it can be adjusted before it targets anyone.',
      confirmLabel: 'Create the copy',
      onConfirm: () => router.post(`/company/marketing/audiences/${id}/duplicate`, {}, { preserveScroll: true }),
    });
  };

  /*
   * The reassurance here matters: people hesitate to delete a Segment because
   * they think it takes the contacts with it. It never can — a Segment never
   * stored any contacts to begin with.
   */
  const handleDelete = (id: number, name: string) => {
    confirm({
      title: `Delete "${name}"?`,
      description:
        'Only the Segment goes — every contact it matched stays exactly where it is. Campaigns that already used it keep their sent history.',
      confirmLabel: 'Delete Segment',
      destructive: true,
      onConfirm: () => router.delete(`/company/marketing/audiences/${id}`, { preserveScroll: true }),
    });
  };

  /*
   * Labelled columns: a segment is judged by how many people it reaches, so that
   * is a column — matching, and "can be messaged" once opted-out contacts are
   * taken out — next to what it targets and whether a campaign ever used it.
   */
  const segmentColumns: CrmColumn<SegmentListItem>[] = [
    {
      key: 'name',
      header: 'Segment',
      primary: true,
      cell: (segment) => (
        <div className="flex min-w-0 items-center gap-3">
          <CrmIconTile icon={Target} />
          <div className="min-w-0">
            <p className="truncate text-[13px] font-semibold text-ovs-crm-text-primary">{segment.name}</p>
            {segment.description && <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{segment.description}</p>}
          </div>
        </div>
      ),
    },
    {
      key: 'rules',
      header: 'Targets',
      hideOnMobile: true,
      cell: (segment) => {
        const chips = describeRules(segment.rules);

        return chips.length === 0 ? (
          <span className="text-[12.5px] text-ovs-crm-text-secondary">Everyone</span>
        ) : (
          <div className="flex flex-wrap gap-1">
            {chips.slice(0, 3).map((chip) => (
              <span key={chip.key} className="crm-soft rounded-full px-2 py-0.5 text-[11px] font-medium text-ovs-crm-text-primary">
                {chip.label}
              </span>
            ))}
            {chips.length > 3 && <span className="px-1 text-[11px] text-ovs-crm-text-muted">+{chips.length - 3}</span>}
          </div>
        );
      },
    },
    {
      key: 'status',
      header: 'Status',
      width: '92px',
      cell: (segment) => (
        <CrmStatusPill tone={segment.status === 'active' ? 'good' : 'neutral'}>{segment.status === 'active' ? 'On' : 'Paused'}</CrmStatusPill>
      ),
    },
    {
      key: 'match',
      header: 'Matching',
      align: 'right',
      width: '92px',
      cell: (segment) => <span className="text-[13px] tabular-nums text-ovs-crm-text-primary">{segment.match_count.toLocaleString('en-IN')}</span>,
    },
    {
      key: 'eligible',
      header: 'Can be messaged',
      align: 'right',
      width: '120px',
      hideOnMobile: true,
      cell: (segment) => (
        <div className="text-right">
          <p className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">{segment.eligible_count.toLocaleString('en-IN')}</p>
          {segment.match_count > segment.eligible_count && (
            <p className="text-[11px] tabular-nums text-ovs-crm-text-muted">{(segment.match_count - segment.eligible_count).toLocaleString('en-IN')} left out</p>
          )}
        </div>
      ),
    },
    {
      key: 'used',
      header: 'Used',
      width: '150px',
      hideOnMobile: true,
      cell: (segment) =>
        segment.campaigns_count > 0 ? (
          <div>
            <p className="text-[12.5px] text-ovs-crm-text-primary">
              {segment.campaigns_count} campaign{segment.campaigns_count === 1 ? '' : 's'}
            </p>
            {segment.last_used_at && <p className="text-[11px] text-ovs-crm-text-muted">Last {relativeDay(segment.last_used_at)}</p>}
          </div>
        ) : (
          <span className="text-[12px] text-ovs-crm-text-muted">Not used yet</span>
        ),
    },
  ];

  return (
    <MarketingShell title="Segments">
      <CrmPageHead
        eyebrow="Marketing"
        title="Segments"
        stats={
          <>
            <CrmPageStat icon={Layers} value={metrics.total_audiences} caption="Reusable targeting definitions" />
            <CrmPageStat
              icon={Target}
              value={metrics.active_audiences}
              chip={
                metrics.total_audiences > metrics.active_audiences
                  ? `${metrics.total_audiences - metrics.active_audiences} paused`
                  : undefined
              }
              chipHue="#E0B21E"
              caption="Switched on"
            />
          </>
        }
        actions={
          mayManage ? (
            <CrmButton tone="primary" icon={Plus} href="/company/marketing/audiences/create">
              Create Segment
            </CrmButton>
          ) : undefined
        }
      />

      <CrmSection
        step={0}
        icon={Target}
        hue="#8B5CF6"
        title="Segments"
        description={`${audiences.total} segment${audiences.total === 1 ? '' : 's'}`}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <CrmSelect
              aria-label="Filter by status"
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                applyFilters({ status: e.target.value });
              }}
              className="w-auto"
            >
              <option value="all">All</option>
              <option value="active">Switched on</option>
              <option value="paused">Paused</option>
            </CrmSelect>

            <div className="relative">
              <Search
                className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted"
                aria-hidden="true"
              />
              <CrmInput
                type="search"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  applyFilters({ search: e.target.value });
                }}
                placeholder="Search Segments"
                aria-label="Search Segments"
                className="w-full pl-9 sm:w-64"
              />
            </div>
          </div>
        }
      >
        <CrmTable
          variant="ruled"
          columns={segmentColumns}
          rows={audiences.data}
          rowKey={(s) => s.id}
          onRowClick={(s) => openSegment(s.id)}
          isFiltered={Boolean(search) || status !== 'all'}
          empty={{
            icon: Target,
            title: 'No Segments yet',
            description: 'A Segment is a saved set of targeting rules a campaign can point at.',
            action: mayManage ? (
              <CrmButton tone="primary" icon={Plus} href="/company/marketing/audiences/create">
                Create the first one
              </CrmButton>
            ) : undefined,
          }}
          emptyFiltered={{ title: 'Nothing matches these filters', description: 'Clear the status or the search.' }}
          rowActions={! mayManage ? undefined : (segment) => (
            <div className="flex items-center gap-1">
              <CrmButton
                size="sm"
                icon={Copy}
                onClick={(e) => {
                  e.stopPropagation();
                  handleDuplicate(segment.id, segment.name);
                }}
              >
                Duplicate
              </CrmButton>
              <button
                type="button"
                aria-label={`Delete ${segment.name}`}
                title="Delete Segment"
                onClick={(e) => {
                  e.stopPropagation();
                  handleDelete(segment.id, segment.name);
                }}
                className="flex h-9 w-9 items-center justify-center rounded-full text-ovs-crm-text-muted transition-colors hover:bg-white hover:text-ovs-crm-danger-text"
              >
                <Trash2 className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          )}
        />

        <CrmPagination
          links={audiences.links}
          from={audiences.from}
          to={audiences.to}
          total={audiences.total}
          className="mt-4"
        />
      </CrmSection>

      {confirmDialog}
    </MarketingShell>
  );
}
