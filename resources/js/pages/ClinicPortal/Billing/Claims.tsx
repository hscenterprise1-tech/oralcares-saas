import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BadgeCheck, IndianRupee, Plus, Send, ShieldCheck, XCircle } from 'lucide-react';
import { BillingTabs, clean, day, Pager, type BillingTab, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { ChoiceCard, SearchPill } from '@/clinic/ui/colourful';
import { Field, Input } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

type Status = 'sent' | 'approved' | 'paid' | 'rejected';

interface Claim {
  id: number;
  patient: { name: string; url: string };
  bill: string | null;
  insurer: string;
  policy_number: string | null;
  claim_number: string | null;
  claimed: number;
  approved: number | null;
  status: Status;
  note: string | null;
  sent_on: string;
  decide_url: string | null;
  paid_url: string | null;
}

interface OpenBill {
  id: number;
  number: string;
  patient: string;
  due: number;
}

/** `InsuranceClaimController::index`: the server is the contract. */
interface Props {
  claims: PagedList<Claim>;
  totals: Record<Status, { claims: number; amount: number }>;
  bills: OpenBill[];
  filters: { status: Status | null };
  store_url: string;
  tabs: BillingTab[];
}

const STATUS: Record<Status, { title: string; badge: string; band: string; icon: typeof Send; colour: string }> = {
  sent: { title: 'Waiting for insurer', badge: 'Waiting', band: 'bg-[linear-gradient(135deg,#1D4ED8,#0EA5E9)]', icon: Send, colour: 'from-[#1D4ED8] to-[#0EA5E9]' },
  approved: { title: 'Passed, money not in', badge: 'Passed', band: 'bg-[linear-gradient(135deg,#B45309,#F59E0B)]', icon: BadgeCheck, colour: 'from-[#B45309] to-[#F59E0B]' },
  paid: { title: 'Money received', badge: 'Paid', band: 'bg-[linear-gradient(135deg,#047857,#10B981)]', icon: IndianRupee, colour: 'from-[#047857] to-[#10B981]' },
  rejected: { title: 'Refused', badge: 'Refused', band: 'bg-[linear-gradient(135deg,#BE123C,#F43F5E)]', icon: XCircle, colour: 'from-[#BE123C] to-[#F43F5E]' },
};

export default function Claims(props: Props) {
  return (
    <ClinicPortalShell title="Insurance">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ claims, totals, bills, filters, store_url, tabs }: Props) {
  const [adding, setAdding] = useState(false);
  const [acting, setActing] = useState<{ claim: Claim; action: 'approve' | 'reject' | 'paid' } | null>(null);
  const show = (status: Status) => router.get(window.location.pathname, clean({ status: filters.status === status ? null : status }), { preserveState: true, preserveScroll: true });

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={ShieldCheck}
        title="Insurance claims"
        description="Claims you have sent to insurance companies, and where each one stands."
        actions={
          <Button tone="primary" icon={Plus} onClick={() => setAdding(true)}>
            New claim
          </Button>
        }
      />
      <BillingTabs tabs={tabs} current="claims" />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {(Object.keys(STATUS) as Status[]).map((key) => (
          <ChoiceCard
            key={key}
            active={filters.status === key}
            onClick={() => show(key)}
            icon={STATUS[key].icon}
            title={`${STATUS[key].title} (${totals[key].claims})`}
            note={formatMoney(totals[key].amount)}
            colour={STATUS[key].colour}
          />
        ))}
      </div>

      {claims.data.length === 0 ? (
        <section className="rounded-2xl border border-cx-line/80 bg-white p-6 shadow-cx-card">
          <EmptyState title={filters.status ? 'No claim here' : 'No claims yet'} description="Make the patient’s bill first, then press “New claim” and pick that bill." />
        </section>
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,280px),1fr))] gap-3">
          {claims.data.map((claim) => (
            <li key={claim.id} className="flex flex-col overflow-hidden rounded-2xl border border-cx-line/80 bg-white shadow-cx-card">
              <div className={cn('flex items-center justify-between gap-3 p-4 text-white', STATUS[claim.status].band)}>
                <div className="min-w-0">
                  <p className="break-words text-[14.5px] font-bold">{claim.insurer}</p>
                  <p className="text-[22px] font-bold tabular-nums">{formatMoney(claim.approved ?? claim.claimed)}</p>
                </div>
                <span className="shrink-0 rounded-full bg-white/20 px-2.5 py-1 text-[12px] font-bold">{STATUS[claim.status].badge}</span>
              </div>
              <div className="flex flex-1 flex-col gap-1 p-4 text-[13px] text-cx-text-2">
                <Link href={claim.patient.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                  {claim.patient.name}
                </Link>
                <p>{[claim.bill ? `Bill ${claim.bill}` : null, `sent ${day(claim.sent_on)}`].filter(Boolean).join(' · ')}</p>
                {(claim.claim_number || claim.policy_number) && <p className="break-all">{[claim.claim_number ? `Claim ${claim.claim_number}` : null, claim.policy_number ? `Policy ${claim.policy_number}` : null].filter(Boolean).join(' · ')}</p>}
                {claim.approved !== null && claim.approved < claim.claimed && <p>Asked for {formatMoney(claim.claimed)}</p>}
                {claim.note && <p className="break-words">{claim.note}</p>}
                {(claim.decide_url || claim.paid_url) && (
                  <div className="mt-auto flex flex-wrap gap-2 pt-3">
                    {claim.decide_url && (
                      <>
                        <Button tone="primary" size="sm" className="flex-1" onClick={() => setActing({ claim, action: 'approve' })}>
                          Passed
                        </Button>
                        <Button size="sm" className="flex-1" onClick={() => setActing({ claim, action: 'reject' })}>
                          Refused
                        </Button>
                      </>
                    )}
                    {claim.paid_url && (
                      <Button tone="primary" size="sm" className="flex-1" onClick={() => setActing({ claim, action: 'paid' })}>
                        Money received
                      </Button>
                    )}
                  </div>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
      <Pager page={claims} query={{ status: filters.status }} />

      {adding && <NewClaim bills={bills} url={store_url} onClose={() => setAdding(false)} />}
      {acting && <Decide {...acting} onClose={() => setActing(null)} />}
    </div>
  );
}

function NewClaim({ bills, url, onClose }: { bills: OpenBill[]; url: string; onClose: () => void }) {
  const [search, setSearch] = useState('');
  const [bill, setBill] = useState<OpenBill | null>(null);
  const [insurer, setInsurer] = useState('');
  const [policy, setPolicy] = useState('');
  const [number, setNumber] = useState('');
  const [amount, setAmount] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const found = bills.filter((row) => `${row.patient} ${row.number}`.toLowerCase().includes(search.trim().toLowerCase())).slice(0, 8);

  const save = () =>
    router.post(
      url,
      { bill_id: bill?.id, insurer: insurer.trim(), policy_number: policy.trim() || null, claim_number: number.trim() || null, claimed_amount: Number(amount) },
      { preserveScroll: true, preserveState: true, onStart: () => setSaving(true), onFinish: () => setSaving(false), onSuccess: onClose, onError: (errors) => setError(Object.values(errors)[0] ?? 'Could not save.') },
    );

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title="New insurance claim"
      footer={
        <>
          <Button onClick={onClose} disabled={saving}>
            Cancel
          </Button>
          <Button tone="primary" onClick={save} loading={saving} disabled={!bill || insurer.trim() === '' || !(Number(amount) > 0)}>
            Save claim
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {error && <Notice tone="danger">{error}</Notice>}
        {bill ? (
          <div className="flex items-center justify-between gap-3 rounded-2xl bg-[#F0FDFA] p-3 ring-1 ring-[#D6E7EC]">
            <p className="min-w-0 break-words text-[14px] font-bold text-cx-nav-ink">
              {bill.patient} · {bill.number} · {formatMoney(bill.due)} due
            </p>
            <Button size="sm" onClick={() => setBill(null)}>
              Change
            </Button>
          </div>
        ) : (
          <div>
            <p className="mb-2 text-[13px] font-bold text-cx-nav-ink">Which bill?</p>
            <SearchPill label="Find a bill" placeholder="Patient name or bill number" value={search} onChange={setSearch} className="sm:max-w-none" />
            <ul className="mt-2 space-y-2">
              {found.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => {
                      setBill(row);
                      setAmount(String(row.due));
                    }}
                    className="w-full rounded-2xl p-3 text-left ring-1 ring-[#D6E7EC] hover:bg-[#F0FDFA]"
                  >
                    <span className="block break-words text-[14px] font-bold text-cx-nav-ink">{row.patient}</span>
                    <span className="text-[12.5px] text-cx-text-2">
                      {row.number} · {formatMoney(row.due)} due
                    </span>
                  </button>
                </li>
              ))}
              {found.length === 0 && <li className="text-[13px] text-cx-text-2">No bill with money due matches.</li>}
            </ul>
          </div>
        )}
        {bill && (
          <>
            <Field label="Insurance company" htmlFor="claim-insurer" required>
              <Input id="claim-insurer" value={insurer} maxLength={120} onChange={(event) => setInsurer(event.target.value)} />
            </Field>
            <Field label="Amount claimed (₹)" htmlFor="claim-amount" required>
              <Input id="claim-amount" type="number" min={1} step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Policy number" htmlFor="claim-policy">
                <Input id="claim-policy" value={policy} maxLength={60} onChange={(event) => setPolicy(event.target.value)} />
              </Field>
              <Field label="Claim number" htmlFor="claim-number">
                <Input id="claim-number" value={number} maxLength={60} onChange={(event) => setNumber(event.target.value)} />
              </Field>
            </div>
          </>
        )}
      </div>
    </Modal>
  );
}

const DECIDE = {
  approve: { title: 'The insurer passed it', label: 'Amount passed (₹)', button: 'Save' },
  reject: { title: 'The insurer refused it', label: 'Why was it refused?', button: 'Mark refused' },
  paid: { title: 'The insurer’s money has arrived', label: 'Payment reference (optional)', button: 'Record the money' },
};

function Decide({ claim, action, onClose }: { claim: Claim; action: keyof typeof DECIDE; onClose: () => void }) {
  const [value, setValue] = useState(action === 'approve' ? String(claim.claimed) : '');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const url = (action === 'paid' ? claim.paid_url : claim.decide_url) as string;
  const field = action === 'approve' ? 'amount' : action === 'reject' ? 'reason' : 'reference';

  const save = () =>
    router.post(url, { action, [field]: value.trim() || null }, { preserveScroll: true, preserveState: true, onStart: () => setSaving(true), onFinish: () => setSaving(false), onSuccess: onClose, onError: (errors) => setError(Object.values(errors)[0] ?? 'Could not save.') });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={DECIDE[action].title}
      description={`${claim.patient.name} · ${claim.insurer} · ${formatMoney(claim.approved ?? claim.claimed)}`}
      footer={
        <>
          <Button onClick={onClose} disabled={saving}>
            Cancel
          </Button>
          <Button tone="primary" onClick={save} loading={saving} disabled={action !== 'paid' && value.trim() === ''}>
            {DECIDE[action].button}
          </Button>
        </>
      }
    >
      <div className="space-y-3">
        {error && <Notice tone="danger">{error}</Notice>}
        <Field label={DECIDE[action].label} htmlFor="claim-decide">
          <Input id="claim-decide" type={action === 'approve' ? 'number' : 'text'} value={value} maxLength={255} onChange={(event) => setValue(event.target.value)} />
        </Field>
        {action === 'paid' && <p className="text-[13px] text-cx-text-2">The money is added to the bill {claim.bill} as an insurance payment.</p>}
      </div>
    </Modal>
  );
}
