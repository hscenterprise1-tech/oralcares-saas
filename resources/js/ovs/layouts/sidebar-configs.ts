import React from 'react';
import {
  LayoutDashboard,
  Briefcase,
  Building2,
  TrendingUp,
  RefreshCw,
  Megaphone,
  FileText,
  BarChart3,
  CheckSquare,
  Bell,
  DollarSign,
  Plug,
  Settings,
  Zap,
  FileSpreadsheet,
  Users,
  ShieldCheck,
  Receipt,
  MessageSquare,
  Target,
  Send,
  Share2,
  Workflow,
  Activity,
  Banknote,
  Wallet,
  Award,
  Clock,
  CalendarCheck,
  CalendarDays,
  LifeBuoy,
  ScrollText,
  Lock,
  UserPlus,
  UserRound,
  Laptop,
  Gauge,
  LucideIcon,
} from 'lucide-react';
import { InstagramIcon } from '@/components/icons/InstagramIcon';

// ─────────────────────────────────────────────────────────────────────────────
// SIDEBAR TYPES & INTERFACES (CANONICAL OVS CONTRACT)
// ─────────────────────────────────────────────────────────────────────────────

export interface SidebarNavItem {
  id: string;
  label: string;
  href: string;
  icon?: LucideIcon | React.ElementType;
  badge?: string | number;
  badgeVariant?: 'neutral' | 'urgent' | 'live';
  permission?: string;
  /** Hide this item for master admins (e.g. personal "assigned to me" views that are only meaningful for individual reps). */
  hideForMasterAdmin?: boolean;
  children?: SidebarNavItem[];
}

export interface SidebarNavSection {
  id: string;
  title: string;
  icon?: LucideIcon | React.ElementType;
  permission?: string;
  items: SidebarNavItem[];
}

// ─────────────────────────────────────────────────────────────────────────────
// THE CANONICAL COMPANY REGISTRY
// ─────────────────────────────────────────────────────────────────────────────

/**
 * One destination in the product.
 *
 * `hue`, `hint`, `keywords` and `group` are presentation hints each consumer
 * picks from: the rail paints with `hue`, the palette shows `hint` and searches
 * `keywords`, the pillar dropdown draws a divider when `group` changes.
 */
export interface ModuleNavItem extends SidebarNavItem {
  /** Rail colour key. Items without one are not offered to a rail. */
  hue?: string;
  /** Palette subtitle. */
  hint?: string;
  /** Extra palette search terms. */
  keywords?: string;
  /** What the palette calls this destination when the menu's own label would not read as an action. */
  paletteLabel?: string;
  /**
   * Sub-heading this item sits under inside its pillar's dropdown.
   *
   * Only Acquisition uses one today: Marketing is nine destinations that belong
   * to the same pillar as the CRM but are not the CRM, and a flat list of
   * fifteen reads as one undifferentiated wall. Items with no group render
   * first, ungrouped.
   */
  group?: string;
  /**
   * Kept out of a workspace rail while remaining in the pillar dropdown.
   *
   * The rail answers "what do I reach for constantly here", not "what exists" —
   * duplicating the whole dropdown into it is how a workspace ends up
   * presenting the same menu twice in two shapes.
   */
  rail?: false;
  /**
   * Other paths this destination owns without listing them.
   *
   * A deal's own page (`/company/crm/leads/12`), a new-deal form and a demo are
   * all the Deals destination, but none starts with `/company/crm/deals`, so on
   * the most-visited page in the CRM no menu entry lit up and nothing said where
   * you were. A path here counts as this destination for "current page" only.
   */
  also?: string[];
}

/**
 * How well a destination claims a path: the length of the longest of its own
 * href or its `also` paths that the path is, or sits beneath. Zero is no claim.
 *
 * The longest claim wins when several destinations match, so a module's home
 * does not light up on every page beneath it.
 */
export function navMatchLength(item: { href: string; also?: string[] }, path: string): number {
  return [item.href, ...(item.also ?? [])]
    .filter((candidate) => candidate !== '#' && (path === candidate || path.startsWith(`${candidate}/`)))
    .reduce((best, candidate) => Math.max(best, candidate.length), 0);
}

/**
 * A pillar: one entry in the header, one dropdown.
 *
 * Pillars answer "where does this live in the product". They are the reader's
 * map: Dashboard, CRM, Marketing, Customers, Finance, People and Admin.
 */
export interface CompanyPillar {
  id: string;
  /** Header label. */
  label: string;
  /** Dropdown section heading. */
  title: string;
  icon: LucideIcon | React.ElementType;
  /**
   * Gate for the whole pillar. Omitted on every pillar below, and that is not
   * an oversight: a pillar now spans what used to be several modules — the
   * Acquisition dropdown holds both CRM and Marketing destinations — so a
   * single gate over it would hide one team's work behind another team's
   * permission. Every item carries the permission its own route enforces, and
   * a pillar whose items all filter out is dropped by the consumer.
   */
  permission?: string;
  items: ModuleNavItem[];
}

/**
 * A workspace: one floating rail, for the pages of one working area.
 *
 * Workspaces answer a different question from pillars — "what is near me while
 * I am working here" — and they are deliberately not the same shape. Revenue &
 * Subscriptions is one pillar holding eight destinations drawn from Finance and
 * Customer Success; a rail of eight is not scannable, and the person reconciling
 * invoices does not want renewals in their peripheral vision.
 *
 * So a rail names item ids and the items themselves are declared once, in the
 * pillars above. A destination therefore still has exactly one declaration: its
 * label, href, icon and permission cannot drift between the menu and the rail
 * because there is only one copy of them.
 */
export interface CompanyWorkspace {
  id: string;
  /** Item ids from COMPANY_MODULES, in rail order. Each must carry a `hue`. */
  rail: string[];
  /** What this workspace's "+ New" offers. */
  create?: SidebarNavItem[];
  /** Where the rail's last slot goes. */
  settingsHref?: string;
  /** Fallback gate for create actions that declare none. */
  permission?: string;
}

/**
 * Every Company/HQ destination, declared once, under seven pillars.
 *
 * The header dropdown, each workspace's floating rail, the command palette and
 * the mobile sheet are all projections of this list. They used to be nine
 * hand-maintained copies, which had already drifted; consolidating them is what
 * the registry is for, and that property survives this reorganisation.
 *
 * Adding a destination is one edit here. There is no second place to update,
 * which is the only durable version of "the menus agree".
 *
 * Rules encoded below:
 *
 *   - A concept has exactly one navigation location.
 *   - Every href is a real page, never a redirect.
 *   - `permission` is the permission the route behind it actually enforces, so
 *     the menu can never offer a surface the server would refuse — and, just as
 *     importantly, never hides one the server would allow.
 *
 * Why five pillars rather than the previous seven modules: Subscriptions sat
 * under Customer Success, Invoices and Payments under Finance, and Packages
 * under Administration — three parts of one revenue story in three menus.
 * Pillar 02 is that story reassembled. Nothing moved on the server; every href
 * below is unchanged.
 */
export const COMPANY_MODULES: CompanyPillar[] = [
  // ───────────────────────────────────────────────────────────────────────────
  // 01 · DASHBOARD — the platform at a glance, and nothing else
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'home',
    label: 'Dashboard',
    title: 'DASHBOARD',
    icon: LayoutDashboard,
    items: [
      /*
       * One destination, so the header draws it as a plain link rather than a
       * dropdown. Its floating rail is the Overview of every other module — see
       * the `home` workspace — which is how the Dashboard leads into the rest of
       * the product without being a menu of it.
       */
      { id: 'ops-dashboard',     label: 'Dashboard',         href: '/company/dashboard',         icon: LayoutDashboard, permission: 'view executive dashboard', hue: '#565F73', hint: 'The platform at a glance',                       keywords: 'dashboard home executive summary platform overview' },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 02 · CRM — before they are a customer
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'crm',
    label: 'CRM',
    title: 'CRM',
    icon: Briefcase,
    /*
     * No pillar gate: each entry names the permission its own route enforces,
     * and a pillar whose entries all filter out is dropped by the consumer.
     *
     * The rail (see the `crm` workspace) is the settled six. Calendar and Sales
     * Teams sit in the dropdown only. Calendar carries no permission: every
     * employee has one, narrowed on the server to what they may already read.
     */
    items: [
      { id: 'crm-overview',       label: 'CRM Overview',   href: '/company/crm/overview',            icon: LayoutDashboard, permission: 'view-crm',        hue: '#2F6BE4', hint: 'Sales performance',                     keywords: 'dashboard home crm' },
      { id: 'deals',              label: 'Deals',          href: '/company/crm/deals',               icon: Briefcase,       permission: 'view-leads',      hue: '#F59245', hint: 'Every opportunity, by stage',           keywords: 'pipeline stages leads prospects clinics lost triage winback', also: ['/company/crm/leads', '/company/crm/demos', '/company/crm/onboarding'] },
      { id: 'trials',             label: 'Trials',         href: '/company/crm/trials',              icon: Zap,             permission: 'view-trials',     hue: '#E0B21E', hint: 'Evaluations',                           keywords: 'evaluation poc' },
      { id: 'commercials',        label: 'Commercials',    href: '/company/crm/quotations',          icon: FileSpreadsheet, permission: 'view-quotations', hue: '#7C6FE0', hint: 'Quotations, payments and invoices',     keywords: 'quotes pricing proposal invoice payment settlement' },
      { id: 'my-work',            label: 'My Work',        href: '/company/crm/my-workspace',        icon: CheckSquare,     permission: 'view-leads',      hue: '#2AA79B', hint: 'Your day, tasks, demos and follow-ups', keywords: 'my day focus queue tasks todo followup demos' },
      { id: 'crm-targets',        label: 'Team & Targets', href: '/company/crm/targets',             icon: Target,          permission: 'view-crm',        hue: '#565F73', hint: 'Targets against what is closed',        keywords: 'sales targets quota team rep performance' },
      { id: 'ops-calendar',       label: 'Calendar',       href: '/company/calendar',                icon: CalendarDays,                                   hue: '#7C6FE0', hint: 'Everything with a date: work, money, holidays and leave', keywords: 'schedule agenda demo followup renewal task week month holiday leave invoice reminder' },
      { id: 'admin-sales-teams',  label: 'Sales Teams',    href: '/company/crm/teams',               icon: Users,           permission: 'manage-sales-teams', hue: '#565F73', hint: 'Assignment and territories',         keywords: 'team rep round robin territory' },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 03 · MARKETING — reach, replies and automation
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'marketing',
    label: 'Marketing',
    title: 'MARKETING',
    icon: Megaphone,
    /*
     * In the order work flows: the database, the targeting drawn from it, what
     * gets sent, what comes back, what runs on its own, then the reporting and
     * the configuration.
     *
     * WhatsApp and Templates live inside Marketing Settings, and Suppression
     * inside Contacts as Compliance. "Segments" is a label only: the route,
     * model and `marketing_campaigns.audience_id` all still say audience.
     */
    items: [
      { id: 'mktg-overview',      label: 'Marketing Overview', href: '/company/marketing/overview',  icon: Megaphone,     permission: 'view-marketing', hue: '#565F73', hint: 'Reach, sends and replies at a glance', keywords: 'dashboard home marketing' },
      { id: 'mktg-contacts',      label: 'Contacts',       href: '/company/marketing/contacts',      icon: Users,         permission: 'view-marketing', hue: '#2F6BE4', hint: 'The marketing contact database',       keywords: 'people database import compliance suppression', also: ['/company/marketing/suppression'] },
      { id: 'mktg-conversations', label: 'Conversations',  href: '/company/marketing/conversations', icon: MessageSquare, permission: 'view-marketing', hue: '#2FA96B', hint: 'The WhatsApp inbox',                   keywords: 'whatsapp inbox reply chat' },
      { id: 'mktg-messages',      label: 'Message Log',    href: '/company/marketing/messages',      icon: ScrollText,    permission: 'view-marketing', hue: '#4F8FE0', hint: 'Every message sent and received',     keywords: 'sent history who what delivered read replied log', rail: false },
      { id: 'mktg-audiences',     label: 'Segments',      href: '/company/marketing/audiences',     icon: Target,        permission: 'view-marketing', hue: '#E0B21E', hint: 'Who a campaign will reach',            keywords: 'audience targeting filter' },
      { id: 'mktg-campaigns',     label: 'Campaigns',      href: '/company/marketing/campaigns',     icon: Send,          permission: 'view-marketing', hue: '#F59245', hint: 'What gets sent',                       keywords: 'blast broadcast send' },
      { id: 'mktg-posts',         label: 'Instagram',      href: '/company/marketing/instagram',     icon: Share2,        permission: 'view-marketing', hue: '#EF5B39', hint: 'Scheduled and published posts',        keywords: 'social post reel instagram' },
      { id: 'mktg-automations',   label: 'Automations',    href: '/company/marketing/automations',   icon: Workflow,      permission: 'view-marketing', hue: '#7C6FE0', hint: 'Rules that run on their own',          keywords: 'journey drip trigger' },
      /* Kept out of the rail: a run log is somewhere you go when an automation misbehaves. */
      { id: 'mktg-execution-logs', label: 'Execution Logs', href: '/company/marketing/executions',   icon: Activity,      permission: 'view-marketing', hint: 'Every automation run', keywords: 'runs history debug failures', rail: false },
      { id: 'mktg-analytics',     label: 'Analytics',      href: '/company/marketing/analytics',     icon: BarChart3,     permission: 'view-marketing', hue: '#3E93A3', hint: 'How the sending performed',            keywords: 'report open click attribution' },
      { id: 'mktg-settings',      label: 'Marketing Settings', href: '/company/marketing/settings',  icon: Settings,      permission: 'view-marketing', hint: 'Sender, pacing, WhatsApp and templates', keywords: 'configuration whatsapp templates quiet hours', rail: false, also: ['/company/marketing/templates', '/company/marketing/whatsapp'] },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 04 · CUSTOMERS — once they are one: accounts, health, plans, support
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'customers',
    label: 'Customers',
    title: 'CUSTOMERS',
    icon: Building2,
    /*
     * Everything about a customer's account in one menu. These used to sit in
     * three: Customer Health under Operations, Subscriptions, Renewals and Usage
     * under Revenue, and Tenant Accounts and Lifecycle under Governance. Every
     * route is unchanged.
     *
     * Customer Health, not "Customer Success". The page reads
     * `customer_success_snapshots` — health score, churn risk, renewal
     * probability.
     */
    items: [
      { id: 'cs-overview',       label: 'Today',                   href: '/company/customer-success',           icon: CalendarCheck, permission: 'view-organizations', hue: '#2FA96B', hint: 'Who needs somebody, what the book earns',        keywords: 'dashboard summary at risk churn health score overview' },
      { id: 'cs-accounts',       label: 'Customers',               href: '/company/customer-success/customers', icon: Users,         permission: 'view-organizations', hue: '#2F6BE4', hint: 'Plan, value, renewal, usage and health',         keywords: 'organisation organization clinic account subscription plan seats usage entitlement mrr billing', also: ['/company/customer-success/accounts', '/company/customer-success/subscriptions', '/company/customer-success/usage', '/company/crm/organizations'] },
      { id: 'cs-renewals',       label: 'Renewals',                href: '/company/customer-success/renewals',  icon: RefreshCw,     permission: 'view-renewals',      hue: '#2AA79B', hint: 'Contracts by how soon they end',                 keywords: 'renew expiry churn' },
      { id: 'cs-setup',          label: 'Setup',                   href: '/company/customer-success/setup',     icon: Workflow,      permission: 'view-organizations', hue: '#F59245', hint: 'Sold and not working yet',                       keywords: 'onboarding provisioning go-live handover lifecycle', also: ['/company/customer-success/lifecycle', '/company/lifecycle'] },
      { id: 'ops-support',       label: 'Support',                 href: '/company/support',                    icon: LifeBuoy,     permission: 'view-support',       hue: '#EF5B39', hint: 'Customer tickets',                               keywords: 'ticket helpdesk issue sla' },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 05 · FINANCE — the money, in one place
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'finance',
    label: 'Finance',
    title: 'FINANCE',
    icon: Banknote,
    /*
     * No pillar gate, and the reason matters: the entries once all said
     * `view-finance` while the routes asked `view-revenue`, `view-invoices`,
     * `view-payments` and `view-expenses`, so a user holding only `view-finance`
     * was shown five entries and refused on four. Each entry names its own
     * route's permission.
     *
     * Plans & Packages is not here: Finance is money in and out, and the price
     * list is catalogue — it sits under Admin, beside the other things only a few
     * people change. A Sales Manager who holds view-plans no longer gets a
     * Finance menu with one entry in it.
     */
    items: [
      { id: 'fin-overview',     label: 'Revenue Overview',    href: '/company/finance',                        icon: Banknote, permission: 'view-finance',       hue: '#2F6BE4', hint: 'The money, summarised',            keywords: 'dashboard home finance' },
      { id: 'fin-revenue',      label: 'Revenue',             href: '/company/finance/revenue',                icon: TrendingUp,      permission: 'view-revenue',       hue: '#2FA96B', hint: 'MRR, ARR and growth',              keywords: 'mrr arr growth' },
      { id: 'fin-invoices',     label: 'Invoices',            href: '/company/finance/invoices',               icon: FileText,        permission: 'view-invoices',      hue: '#7C6FE0', hint: 'What has been billed',             keywords: 'bill billing' },
      { id: 'fin-payments',     label: 'Payments',            href: '/company/finance/payments',               icon: DollarSign,      permission: 'view-payments',      hue: '#C25A8A', hint: 'To collect, and what came in',     keywords: 'collection settlement received due pending record' },
      { id: 'fin-vendors',      label: 'Vendors & Bills',     href: '/company/finance/vendors',                icon: Building2,       permission: 'view-expenses',      hue: '#3E93A3', hint: 'Suppliers and repeating bills',    keywords: 'vendor supplier recurring rent subscription' },
      { id: 'fin-gst',          label: 'GST Report',          href: '/company/finance/gst',                    icon: FileSpreadsheet, permission: 'view-invoices',      hue: '#7C6FE0', hint: 'A month of tax figures',           keywords: 'tax gst return cgst sgst igst export' },
      { id: 'fin-expenses',     label: 'Expenses',            href: '/company/finance/expenses',               icon: Receipt,         permission: 'view-expenses',      hue: '#F59245', hint: 'What has gone out',                keywords: 'cost spend' },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 06 · PEOPLE & HR — unchanged, and correct
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'people',
    label: 'People',
    title: 'PEOPLE & HR',
    icon: Users,
    /*
     * No pillar gate: Attendance and Leave are open to anybody with an employee
     * record — a person is entitled to their own day and their own leave
     * without a company-wide read grant — and their controllers narrow every
     * query through `PeopleScope::restrict()`.
     */
    items: [
      /* No permission: everybody has their own page, narrowed on the server to their own record. */
      { id: 'people-me',         label: 'My Space',      href: '/company/me',                icon: UserRound,                                   hue: '#2FA96B', hint: 'Your day, leave, pay, claims and papers', keywords: 'self service payslip claim reimbursement my profile' },
      /* No permission: everybody sees their own work and goals, narrowed on the server. */
      { id: 'people-tasks',      label: 'Tasks',         href: '/company/work',              icon: CheckSquare,                                 hue: '#F59245', hint: 'Internal work, yours and given',  keywords: 'todo task assign work' },
      { id: 'people-performance', label: 'Performance',  href: '/company/performance',       icon: Target,                                      hue: '#7C6FE0', hint: 'Goals and reviews',               keywords: 'appraisal review goal rating', rail: false },
      { id: 'people-employees',  label: 'Employees',     href: '/company/people/employees',  icon: Users,         permission: 'view-employees',  hue: '#2F6BE4', hint: 'The people who work here',        keywords: 'staff headcount directory' },
      { id: 'people-structure',  label: 'Org Structure', href: '/company/people/structure',  icon: Building2,     permission: 'employees.view',  hue: '#7C6FE0', hint: 'Departments and reporting lines', keywords: 'department team hierarchy' },
      /*
       * Attendance and Leave carry no `permission`, deliberately: neither route
       * has a `can:` guard, both controllers scope their rows through
       * `PeopleScope::restrict()`, and a menu stricter than the server it fronts
       * hides the page from exactly the people it exists to serve.
       */
      { id: 'people-attendance', label: 'Attendance',    href: '/company/people/attendance', icon: Clock,         hue: '#3E93A3', hint: 'Who is in today',                keywords: 'present absent shift clock my attendance holiday weekly off', also: ['/company/people/working-calendar'] },
      { id: 'people-leave',      label: 'Leave',         href: '/company/people/leave',      icon: CalendarCheck, hue: '#2AA79B', hint: 'Requests, balances and types',   keywords: 'holiday absence pto my leave', also: ['/company/people/leave-types'] },
      { id: 'people-payroll',    label: 'Payroll',       href: '/company/people/payroll',    icon: Wallet,        permission: 'view-payroll',    hue: '#E0894A', hint: 'Periods, entries and payslips',  keywords: 'salary pay period payslip' },
      { id: 'people-hiring',     label: 'Hiring',        href: '/company/people/hiring',     icon: UserPlus,      permission: 'manage-employees', hue: '#F59245', hint: 'Open positions and candidates', keywords: 'recruitment job candidate interview offer' },
      { id: 'people-assets',     label: 'Assets',        href: '/company/people/assets',     icon: Laptop,        permission: 'view-employees',   hue: '#7C6FE0', hint: 'Company equipment and who has it', keywords: 'laptop phone sim device inventory', rail: false },
      { id: 'people-notices',    label: 'Announcements', href: '/company/people/announcements', icon: Megaphone,                               hue: '#C25A8A', hint: 'Notices to the whole company', keywords: 'notice board news policy' },
      { id: 'people-incentives', label: 'Incentives',    href: '/company/people/incentives', icon: Award,         permission: 'view-incentives', hue: '#C25A8A', hint: 'Commission and bonuses',         keywords: 'commission bonus reward' },
    ],
  },

  // ───────────────────────────────────────────────────────────────────────────
  // 07 · ADMIN — access, oversight, connections and configuration
  // ───────────────────────────────────────────────────────────────────────────
  {
    id: 'admin',
    label: 'Admin',
    title: 'ADMINISTRATION',
    icon: ShieldCheck,
    items: [
      /*
       * The Super Admin Command Center. Its `permission` is not a catalogue
       * permission: the Gate asks for four at once (see `CommandCenterAccess`),
       * and a menu entry carries one string. `company.command-center` is the
       * Gate's own name, and the server adds it to the signed-in user's
       * permission list only when that Gate would let them in — so this entry,
       * the Dashboard's "Open Command Center" shortcut (through `useCanReach`)
       * and the palette all ask the one shared guard and get the Gate's answer.
       * The route still enforces the Gate itself; hiding an entry protects
       * nothing. Not on any rail: the floating rails are unchanged.
       */
      { id: 'admin-command-center', label: 'Command Center',    href: '/company/command-center',             icon: Gauge,       permission: 'company.command-center', hue: '#235496', hint: 'Approvals, alerts, operations and system health',  keywords: 'super admin command center approvals inbox alerts operations system health overview', paletteLabel: 'Go to Command Center' },
      { id: 'admin-roles',       label: 'Roles & Permissions',   href: '/company/people/roles',               icon: Lock,        permission: 'roles.manage',       hue: '#2FA96B', hint: 'What each role may do',               keywords: 'role permission grant rbac' },
      { id: 'admin-security',    label: 'Security',               href: '/company/security',                   icon: ShieldCheck, permission: 'view-audit-logs',    hue: '#EF5B39', hint: 'Route guards, sign-ins and sessions', keywords: 'access guard login session policy' },
      /*
       * Audit is not folded into Security: Security answers "who can get in and
       * what may they reach"; Audit answers "who did what", unioning
       * `activities` with `company_employee_activities`.
       */
      { id: 'admin-audit',       label: 'Audit',                  href: '/company/audit',                      icon: ScrollText,  permission: 'view-audit-logs',    hue: '#7C6FE0', hint: 'Who did what, across the platform',   keywords: 'history activity trail log' },
      /*
       * Integrations is read-only — its controller "reports whether what was
       * connected is still working" — so it is oversight, not configuration.
       * Connecting a number happens in Marketing settings.
       */
      { id: 'admin-integrations', label: 'Integrations',          href: '/company/integrations',               icon: Plug,        permission: 'view-integrations',  hue: '#2F6BE4', hint: 'Connected systems and their health',  keywords: 'connection webhook api whatsapp instagram' },
      { id: 'admin-clinic-whatsapp', label: 'Clinic WhatsApp',    href: '/company/clinic-whatsapp',            icon: MessageSquare, permission: 'view-integrations', hue: '#25A55F', hint: 'Common and clinic-owned patient numbers', keywords: 'whatsapp clinic number patient messages templates activation' },
      { id: 'admin-packages',   label: 'Plans & Packages',    href: '/company/admin/packages',                 icon: Award,           permission: 'view-plans',         hue: '#E0B21E', hint: 'What may be sold',                 keywords: 'plan catalogue pricing tier package' },
      /*
       * The platform's *sending* — what went out, what failed, what is queued.
       * Not the reader's inbox, which is a personal utility on the avatar.
       */
      { id: 'ops-notifications', label: 'Delivery Log',           href: '/company/notifications-ops',          icon: Bell,        permission: 'view-notifications', hue: '#E0B21E', hint: 'Every message the platform sent, and what failed', keywords: 'delivery queue failed bounce sending health' },
      { id: 'ops-reports',       label: 'Reports',                href: '/company/reports',                    icon: BarChart3,   permission: 'view-reports',       hue: '#C25A8A', hint: 'Revenue, pipeline and customers over a window', keywords: 'report export period' },
      /*
       * The one canonical Settings destination for Company/HQ: a directory that
       * either shows a module's configuration or deep-links to the page that owns
       * it. It renders no privileged data of its own, so it carries no
       * `permission` — each link inside enforces its target route's. Dropdown
       * only: every rail already ends in a Settings icon via `settingsHref`.
       */
      { id: 'admin-settings',    label: 'Settings',               href: '/company/administration/settings',    icon: Settings,    hint: 'Company profile, access and company-wide settings',  keywords: 'settings configuration preferences administration', rail: false },
    ],
  },
];

// ─────────────────────────────────────────────────────────────────────────────
// WORKSPACES — the floating rails, drawn from the pillars above
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Each page shell's rail, by workspace id.
 *
 * These ids are the contract the module shells call with — `moduleRail('crm')`,
 * `moduleRail('people')` and so on — and they stay exactly as they were, so no
 * shell changed in this reorganisation.
 *
 * A rail lists ids, never destinations. Every label, href, icon and permission
 * lives once, in COMPANY_MODULES; `moduleRail()` fails loudly on an id that is
 * not declared there, so a rail cannot outlive the destination it points at.
 */
export const COMPANY_WORKSPACES: CompanyWorkspace[] = [
  /*
   * The Dashboard's rail: the Overview of every module, so the one page that is
   * only a dashboard still leads into the rest of the product. Admin has no
   * overview of its own — its Settings directory is the rail's last slot.
   */
  {
    id: 'home',
    rail: ['crm-overview', 'mktg-overview', 'cs-overview', 'fin-overview', 'people-employees'],
    settingsHref: '/company/administration/settings',
  },
  {
    id: 'crm',
    rail: ['my-work', 'crm-overview', 'deals', 'trials', 'commercials', 'crm-targets'],
    create: [
      { id: 'new-lead', label: 'Lead', href: '/company/crm/leads/create', icon: Briefcase, permission: 'create leads' },
    ],
    settingsHref: '/company/crm/settings',
    permission: 'view-crm',
  },
  {
    id: 'marketing',
    rail: [
      'mktg-overview', 'mktg-contacts', 'mktg-conversations', 'mktg-audiences',
      'mktg-campaigns', 'mktg-posts', 'mktg-automations', 'mktg-analytics',
    ],
    create: [
      { id: 'mktg-new-contact',    label: 'Contact',    href: '/company/marketing/contacts?create=1',  icon: UserPlus, permission: 'view-marketing' },
      { id: 'mktg-new-segment',    label: 'Segment',    href: '/company/marketing/audiences/create',   icon: Target,   permission: 'view-marketing' },
      { id: 'mktg-new-automation', label: 'Automation', href: '/company/marketing/automations/create', icon: Zap,      permission: 'view-marketing' },
    ],
    settingsHref: '/company/marketing/settings',
    permission: 'view-marketing',
  },
  {
    id: 'finance',
    rail: ['fin-overview', 'fin-revenue', 'fin-invoices', 'fin-payments', 'fin-vendors', 'fin-gst', 'fin-expenses'],
    create: [
      { id: 'fin-new-expense', label: 'Expense', href: '/company/finance/expenses?create=1', icon: Receipt, permission: 'manage-expenses' },
    ],
    settingsHref: '/company/administration/settings?tab=revenue',
  },
  {
    id: 'people',
    rail: ['people-me', 'people-tasks', 'people-employees', 'people-attendance', 'people-leave', 'people-payroll', 'people-hiring', 'people-notices'],
    create: [
      { id: 'people-new-employee', label: 'Employee', href: '/company/people/employees/create', icon: UserPlus, permission: 'manage-employees' },
    ],
    settingsHref: '/company/administration/settings?tab=people',
  },
  {
    id: 'customer-success',
    rail: ['cs-overview', 'cs-accounts', 'cs-renewals', 'cs-setup', 'ops-support'],
    settingsHref: '/company/administration/settings',
  },
  {
    id: 'administration',
    rail: ['admin-roles', 'admin-security', 'admin-audit', 'admin-integrations', 'admin-packages', 'ops-notifications', 'ops-reports'],
    create: [
      { id: 'admin-new-package', label: 'Package', href: '/company/admin/packages?create=1', icon: Briefcase, permission: 'manage-packages' },
    ],
    settingsHref: '/company/administration/settings',
  },
];

// ─────────────────────────────────────────────────────────────────────────────
// PROJECTIONS — every consumer reads the registry through one of these
// ─────────────────────────────────────────────────────────────────────────────

/** Every destination in the product, flattened, keyed by id. */
const ITEM_INDEX: Record<string, ModuleNavItem> = COMPANY_MODULES.reduce(
  (index, pillar) => {
    for (const item of pillar.items) {
      index[item.id] = item;
    }

    return index;
  },
  {} as Record<string, ModuleNavItem>
);

/** The pillar a destination belongs to, by id. */
export function companyPillar(id: string): CompanyPillar {
  const found = COMPANY_MODULES.find((pillar) => pillar.id === id);

  if (! found) {
    throw new Error(`Unknown company pillar "${id}" — it must be declared in COMPANY_MODULES.`);
  }

  return found;
}

/** One workspace's rail definition, by id. */
export function companyWorkspace(id: string): CompanyWorkspace {
  const found = COMPANY_WORKSPACES.find((workspace) => workspace.id === id);

  if (! found) {
    throw new Error(`Unknown company workspace "${id}" — it must be declared in COMPANY_WORKSPACES.`);
  }

  return found;
}

/**
 * The destinations a workspace puts on its floating rail.
 *
 * Resolved from ids, so a rail entry whose destination has been renamed or
 * removed throws at module load rather than rendering a link to nowhere.
 * Anything marked `rail: false`, and anything with no hue, is refused: the rail
 * is deliberately allowed to be shorter than the pillar it draws from, and is
 * never allowed to contain something the pillar does not.
 */
export function moduleRail(id: string): Array<{ icon: LucideIcon; label: string; href: string; hue: string; also?: string[] }> {
  return companyWorkspace(id).rail.map((itemId) => {
    const item = ITEM_INDEX[itemId];

    if (! item) {
      throw new Error(`Workspace "${id}" rails to unknown destination "${itemId}" — declare it in COMPANY_MODULES.`);
    }

    if (item.rail === false || ! item.hue) {
      throw new Error(`Destination "${itemId}" is not railable — it needs a hue and must not set \`rail: false\`.`);
    }

    return {
      icon: item.icon as LucideIcon,
      label: item.label,
      href: item.href,
      hue: item.hue,
      also: item.also,
    };
  });
}

/** A workspace's "+ New" entries, or none. */
export function moduleCreate(id: string): Array<{ label: string; href: string; icon: LucideIcon; permission: string }> {
  const workspace = companyWorkspace(id);

  return (workspace.create ?? []).map((item) => ({
    label: item.label,
    href: item.href,
    icon: item.icon as LucideIcon,
    /*
     * A create action with no permission would be offered to everybody and
     * then refused by the route, so an undeclared one is treated as the
     * workspace's own gate rather than as "anyone".
     */
    permission: item.permission ?? workspace.permission ?? '',
  }));
}

/**
 * Every "New …" the product offers, grouped by the module that owns it.
 *
 * The header's New menu is the same everywhere, so a Finance page can start a
 * lead and a CRM page can log an expense; each entry still carries the
 * permission its route enforces.
 */
export function allCreate(): Array<{ group: string; label: string; href: string; icon: LucideIcon; permission: string }> {
  const groups: Array<[string, string]> = [['crm', 'CRM'], ['marketing', 'Marketing'], ['finance', 'Finance'], ['people', 'People'], ['administration', 'Admin']];

  return groups.flatMap(([id, group]) => moduleCreate(id).map((item) => ({ ...item, group })));
}

/** Where a workspace's rail sends its last slot. */
export function moduleSettingsHref(id: string): string {
  return companyWorkspace(id).settingsHref ?? '/profile';
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. EXECUTIVE / COMPANY NAVIGATION CONFIG (derived)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * The header pillars and the mobile sheet — the registry, projected.
 *
 * The name is kept because four consumers read it and none of them care that
 * a section is now a pillar rather than a module.
 */
export const EXECUTIVE_NAV_GROUPS: SidebarNavSection[] = COMPANY_MODULES.map((pillar) => ({
  id: pillar.id,
  title: pillar.title,
  icon: pillar.icon,
  permission: pillar.permission,
  items: pillar.items,
}));

/**
 * Platform Overview, still exported under its old name.
 *
 * It is no longer a standalone header pill — it opens the Operations &
 * Monitoring pillar, which is what it summarises. The legacy sidebar still
 * asks for a top item, so it is derived from the pillar rather than declared
 * a second time: the two cannot disagree about where Dashboard points.
 */
export const EXECUTIVE_TOP_LEVEL_DASHBOARD: SidebarNavItem = companyPillar('home').items[0];

/**
 * The CRM's destinations, kept as a named export.
 *
 * CrmShell and the command palette were built against this, and the CRM's own
 * navigation is settled — pointing the name at the registry keeps that
 * behaviour identical while removing the second list.
 */
export const CRM_DESTINATIONS = companyWorkspace('crm').rail.map((id) => ITEM_INDEX[id]) as Array<
  ModuleNavItem & { hue: string; hint: string; keywords?: string }
>;

/** What the CRM's "+ New" button offers. */
export const CRM_CREATE_ACTIONS: SidebarNavItem[] = companyWorkspace('crm').create ?? [];

// ─────────────────────────────────────────────────────────────────────────────
// 2. ENTERPRISE / CLINIC PORTAL NAVIGATION CONFIG
// ─────────────────────────────────────────────────────────────────────────────

export const ENTERPRISE_NAV_GROUPS: SidebarNavSection[] = [
  {
    id: 'general',
    title: 'General',
    items: [
      { id: 'dashboard', label: 'Dashboard', href: '/company/dashboard', icon: LayoutDashboard },
    ],
  },
  /*
   * The CRM group that used to sit here is gone.
   *
   * It duplicated Deals, Tasks and Accounts — destinations EXECUTIVE_NAV_GROUPS
   * and the CRM command palette already own — and gated them on `view_leads`,
   * `view_tasks` and `view_organizations`, three permission names that exist on
   * no role in this application. Every one of those items was therefore
   * invisible to every user for as long as it sat in the menu. Removing it
   * changes nothing a reader could see and leaves one CRM map instead of two.
   */
  /*
   * Finance, Development and System used to follow.
   *
   * Finance repeated three destinations EXECUTIVE_NAV_GROUPS already carries
   * with working permissions. Development and System pointed at
   * `/company/dev/api-keys`, `/company/dev/webhooks`, `/company/settings` and
   * `/company/team` — four paths with no route, controller or page behind them.
   * All seven items were gated on permission names this application does not
   * define, so none of them has ever been visible to anybody.
   */
];
