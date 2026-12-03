import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { CrmButton, CrmFormField, CrmInput, CrmModal } from '@/pages/Company/design';
import type { Deal } from '../deal';

/**
 * Where the clinic is, asked for on the deal itself.
 *
 * A lead that arrives from WhatsApp or a form usually has no street address, and a
 * demo or a trial cannot be booked without one. This is the short form the rep
 * meets the moment they try, instead of a refusal and a trip to another page.
 */
export function DealAddressModal({
  open,
  onClose,
  deal,
  onSaved,
}: {
  open: boolean;
  onClose: () => void;
  deal: Deal;
  /** Runs after the address is saved, so the step the rep was on can carry on. */
  onSaved?: () => void;
}) {
  const form = useForm({
    postal_code: deal.postal_code ?? '',
    address: deal.address ?? '',
    area: deal.area ?? '',
    city: deal.city ?? '',
    state: deal.state ?? '',
    country: deal.country ?? 'India',
  });
  const [looking, setLooking] = useState(false);

  const lookUp = async (pincode: string) => {
    if (!/^\d{6}$/.test(pincode)) return;

    setLooking(true);

    try {
      const response = await fetch(`/api/v1/geo/pincode/${pincode}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });

      if (!response.ok) return;

      const { data: geo } = await response.json();

      form.setData((current) => ({
        ...current,
        country: geo.country?.name ?? current.country,
        state: geo.state?.name ?? current.state,
        city: geo.city?.name ?? current.city,
        area: current.area || geo.areas?.[0]?.name || '',
      }));
    } catch {
      /* Looking it up is a convenience; the rep can type the rest. */
    } finally {
      setLooking(false);
    }
  };

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    form.put(route('company.crm.leads.update', deal.id), {
      preserveScroll: true,
      onSuccess: () => {
        onClose();
        onSaved?.();
      },
    });
  };

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title={`Clinic address — ${deal.company_name}`}
      description="A demo or a trial needs the clinic's address, city and state on file."
    >
      <form onSubmit={submit} className="space-y-3.5">
        <CrmFormField label="Pincode" hint={looking ? 'Looking it up…' : 'Six digits fills in city and state'} error={form.errors.postal_code}>
          <CrmInput
            inputMode="numeric"
            maxLength={6}
            value={form.data.postal_code}
            onChange={(e) => {
              const value = e.target.value.replace(/\D/g, '').slice(0, 6);
              form.setData('postal_code', value);
              if (value.length === 6) void lookUp(value);
            }}
          />
        </CrmFormField>

        <CrmFormField label="Street address" required error={form.errors.address}>
          <CrmInput value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} placeholder="Building, street, locality" />
        </CrmFormField>

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <CrmFormField label="City" required error={form.errors.city}>
            <CrmInput value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} />
          </CrmFormField>
          <CrmFormField label="State" required error={form.errors.state}>
            <CrmInput value={form.data.state} onChange={(e) => form.setData('state', e.target.value)} />
          </CrmFormField>
        </div>

        <div className="flex justify-end gap-2 pt-1">
          <CrmButton type="button" onClick={onClose}>
            Cancel
          </CrmButton>
          <CrmButton
            type="submit"
            tone="primary"
            loading={form.processing}
            disabled={!form.data.address.trim() || !form.data.city.trim() || !form.data.state.trim()}
          >
            Save address
          </CrmButton>
        </div>
      </form>
    </CrmModal>
  );
}
