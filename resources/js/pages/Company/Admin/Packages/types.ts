export interface Package {
  id: number;
  name: string;
  description: string | null;
  price: number;
  billing_period: 'monthly' | 'yearly';
  max_users: number;
  additional_user_price: number | null;
  max_doctors: number;
  max_staff: number | null;
  max_branches: number;
  storage_limit_gb: number;
  is_active: boolean;
  is_trial_available: boolean;
  trial_duration_days: number;
  subscriptions_count: number;
  /** The keys of the `CompanyFeature` rows attached to this plan — see `EntitlementResolver::modulesFor()`. */
  module_keys: string[];
  /** The specialty product the package sells ("Dental"), or null for a general package. */
  specialty?: string | null;
}

export interface CompanyFeatureOption {
  id: number;
  key: string;
  name: string;
  description: string | null;
}

export interface SpecialtyModuleOption {
  key: string;
  label: string;
}

export interface PackagesIndexProps {
  addons?: Addon[];
  entitlementOptions?: AddonOption[];
  packages: Package[];
  /** The ordinary modules a package can include. */
  features: CompanyFeatureOption[];
  /** The specialty products a package can sell — at most one per package. */
  specialtyModules?: SpecialtyModuleOption[];
  /** True when a catalogue price already holds the GST (the billing default); false when GST is added on top. */
  pricesIncludeGst?: boolean;
  gstRate?: number;
}

export interface AddonOption {
  value: string;
  label: string;
}

/** One row of the add-on catalogue — what can be sold on top of a plan. */
export interface Addon {
  id: number;
  name: string;
  type: string | null;
  /** What buying it grants: a limit key, `module:<key>`, or null for a plain service. */
  entitlement: string | null;
  price: number;
  pricing_basis: 'flat' | 'per_user' | 'per_month';
  is_active: boolean;
  /** Quotations that carry it; above zero it can be switched off but not deleted. */
  quoted_count: number;
}
