/**
 * Each module of the Company portal has two colours of its own.
 *
 * They paint the page's ground, the head of every card and table, and the empty
 * states — so a whole page reads as one design, and moving between modules is
 * visible before a word is read. `CrmCanvas` publishes them as the CSS
 * variables `--crm-accent` and `--crm-accent-2`.
 */
export const MODULE_ACCENTS = {
  home: ['#4F7DF3', '#9B6CF0'],
  crm: ['#3B6FE8', '#8B6CF0'],
  marketing: ['#8B5CF6', '#E8649E'],
  customers: ['#0EA5B7', '#4F86F7'],
  finance: ['#12A66B', '#22B3D6'],
  people: ['#F2852E', '#EC5F8C'],
  admin: ['#5B63D8', '#2FA4D9'],
} as const;

export type CompanyModuleKey = keyof typeof MODULE_ACCENTS;

/** Which module a Company address belongs to. */
export function moduleOfPath(url: string): CompanyModuleKey {
  const path = url.split(/[?#]/)[0];
  const starts = (...prefixes: string[]) => prefixes.some((prefix) => path === prefix || path.startsWith(`${prefix}/`));

  if (starts('/company/crm')) return 'crm';
  if (starts('/company/marketing')) return 'marketing';
  if (starts('/company/customer-success', '/company/support', '/company/lifecycle', '/company/subscriptions', '/company/usage')) return 'customers';
  if (starts('/company/finance')) return 'finance';
  /* Roles live under People in the address but under Admin in the menu. */
  if (starts('/company/people/roles')) return 'admin';
  if (starts('/company/people')) return 'people';
  if (starts('/company/admin', '/company/administration', '/company/audit', '/company/security', '/company/integrations', '/company/clinic-whatsapp', '/company/notifications-ops', '/company/workflows', '/company/reports')) return 'admin';

  return 'home';
}
