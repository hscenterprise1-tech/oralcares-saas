import { formatNumber } from '@/clinic/ui/visuals';

export type Status = 'ok' | 'low' | 'out' | 'inactive';

export interface Item {
  id: number;
  sku: string;
  name: string;
  category: string;
  unit: string;
  brand: string | null;
  minimum_stock: number;
  is_active: boolean;
  on_hand: number;
  expired_quantity: number;
  expiring_soon: number;
  next_expiry: string | null;
  status: Status;
  value: number;
}

export interface Batch {
  id: number;
  item_id: number;
  batch_number: string;
  expiry_date: string | null;
  quantity: number;
  expired: boolean;
}

export interface Movement {
  id: number;
  when: string | null;
  type: string;
  item: string | null;
  unit: string | null;
  quantity: number;
  batch: string | null;
  expiry: string | null;
  by: string | null;
  vendor: string | null;
  unit_cost: number | null;
  invoice: string | null;
  reason: string | null;
  notes: string | null;
}

export interface Option {
  value: string;
  label: string;
}

export interface Named {
  id: number;
  name: string;
}

export const SURFACE = 'rounded-[24px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]';

export const qty = (value: number): string => formatNumber(Math.round(value * 100) / 100);
