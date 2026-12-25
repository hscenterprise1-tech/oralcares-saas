/**
 * What the server sends the customer's page. The server is the contract: a
 * field named here that it does not send renders as nothing.
 */
import type { OrderRow, PlanChoice } from '../../components/Billing';
import type { AddonChoice, ContractAddon } from '../../components/ContractAddons';
import type { Standing } from '../../components/care';
import type { JourneyStep } from './Journey';

export interface Account {
  id: number;
  name: string;
  legal_name?: string | null;
  contact_person?: string | null;
  owner_name?: string | null;
  email?: string | null;
  mobile?: string | null;
  gst?: string | null;
  website?: string | null;
  address?: string | null;
  city?: string | null;
  state?: string | null;
  health_score: number;
  renewal_probability?: number;
  churn_risk: string;
  expansion_opportunity?: boolean;
  stage?: string;
  assigned_user?: { id: number; name: string; email: string } | null;
}

export interface ActiveSubscription {
  id: number;
  planName: string;
  planId?: number | null;
  status: string;
  mrr: string;
  mrr_raw?: number | null;
  arr: string;
  arr_raw?: number | null;
  startsAt: string | null;
  endsAt: string | null;
  renewalDate: string | null;
  daysToRenewal: number | null;
  billingPeriod?: string;
  addons?: ContractAddon[];
  max_doctors?: number | null;
  max_staff?: number | null;
}

export interface SubscriptionRow {
  id: number;
  planName: string;
  status: string;
  mrr: string;
  arr: string;
  renewalDate: string | null;
}

export interface Entitlements {
  purchased_seats: number;
  used_seats: number;
  purchased_doctors: number | null;
  purchased_branches: number;
  active_branches: number;
  has_subscription: boolean;
}

export interface HealthData {
  total_score: number;
  status: string;
  dimensions: Record<string, { score: number; max: number; label: string }>;
  churn_reasons?: string[];
  churn_overridden?: boolean;
  health_overridden?: boolean;
  overridden_by?: string | null;
}

export interface ActivityRow {
  id: number;
  type: string;
  description: string;
  created_at?: string;
  user?: { id: number; name: string } | null;
}

export interface FollowUp {
  id: number;
  title: string;
  due_on: string | null;
  is_overdue: boolean;
  assignee: string | null;
}

export interface SupportTicketRow {
  id: number;
  reference: string;
  subject: string;
  status: string;
  priority: string;
  category?: string | null;
  opened_at?: string | null;
  resolved_at?: string | null;
  breaching_sla: boolean;
}

export interface Onboarding {
  template_name?: string | null;
  steps?: Array<{ key: string; label: string; description?: string | null; is_required: boolean }>;
  status: string;
  current_step: string | null;
  completed_steps?: string[];
}

export interface Branch {
  id: number;
  name: string;
  status?: string;
  is_main: boolean;
  city?: string | null;
  state?: string | null;
  phone?: string | null;
  chairs?: number;
}

export interface Clinic {
  id: number;
  name: string;
  slug: string;
  status: string;
  branches: Branch[];
}

export interface Contact {
  id: number;
  name: string;
  email?: string | null;
  phone?: string | null;
  designation?: string | null;
  role?: string | null;
  is_primary: boolean;
  decision_power?: string | null;
}

export interface PrimaryAdmin {
  id: number;
  name: string;
  email: string;
  email_verified_at?: string | null;
}

export interface Invoice {
  id: number;
  invoice_number: string;
  status: string;
  total_amount: number;
  issued_at?: string | null;
  paid_at?: string | null;
}

export interface Quotation {
  id: number;
  quotation_number: string;
  status: string;
  total_amount: number;
  created_at?: string | null;
}

export interface CommercialDocumentRow {
  id: number;
  document_number: string;
  type: string;
  status: string;
  total_amount: number;
}

export interface AttachedFile {
  id: number;
  title: string;
  file_type?: string;
  created_at?: string;
  uploader?: { name: string } | null;
}

export interface License {
  id: number;
  plan_name: string | null;
  status: string;
  max_users: number | null;
  max_branches: number | null;
  storage_gb: number | null;
  expires_at: string | null;
  is_active: boolean;
  enabled_modules: string[];
}

export interface Attention {
  tone: 'bad' | 'warn' | 'info';
  title: string;
  detail?: string | null;
  action?: string | null;
  tab?: string | null;
}

export interface AccountPageProps {
  account: Account;
  standing: Standing;
  activeTab?: string;
  validTabs?: Record<string, string>;
  /** `manage` administers the account; `manageContract` acts on its contract (renew, change plan, bills, value). */
  can?: { manage?: boolean; manageContract?: boolean; update?: boolean };
  staff?: Array<{ id: number; name: string }>;
  followUps?: FollowUp[];
  activeSubscription?: ActiveSubscription | null;
  subscriptions?: SubscriptionRow[];
  entitlements?: Entitlements;
  plans?: PlanChoice[];
  addonCatalogue?: AddonChoice[];
  gstFactor?: number;
  journey?: JourneyStep[];
  orders?: OrderRow[];
  daysSinceContact?: number | null;
  attention?: Attention[];
  healthData?: HealthData;
  onboarding?: Onboarding;
  clinics?: Clinic[];
  eligibleOwners?: Array<{ id: number; name: string; email: string }>;
  contacts?: Contact[];
  primaryAdmin?: PrimaryAdmin | null;
  activities?: ActivityRow[];
  supportTickets?: SupportTicketRow[];
  invoices?: Invoice[];
  quotations?: Quotation[];
  commercialDocuments?: CommercialDocumentRow[];
  attachedFiles?: AttachedFile[];
  license?: License | null;
}
