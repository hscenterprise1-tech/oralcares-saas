import { useState, type FormEvent, type ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Button } from '@/clinic/ui/Button';
import { Modal } from '@/clinic/ui/Modal';

export function useErrors(): Record<string, string> {
  return usePage<{ errors: Record<string, string> }>().props.errors ?? {};
}

/** One form dialog: posts, shows the server's refusal inside the dialog, and closes on success. */
export function FormModal({ title, description, url, method = 'post', data, onClose, submitLabel, children, size = 'md' }: { title: string; description?: string; url: string; method?: 'post' | 'put'; data: Record<string, unknown>; onClose: () => void; submitLabel: string; children: ReactNode; size?: 'sm' | 'md' | 'lg' }) {
  const errors = useErrors();
  const [busy, setBusy] = useState(false);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    router[method](url, data as Record<string, string>, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: (page) => {
        if (!(page.props.errors as Record<string, string> | undefined)?.inventory) {
          onClose();
        }
      },
    });
  };

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      title={title}
      description={description}
      size={size}
      footer={
        <div className="flex w-full flex-wrap items-center justify-end gap-2">
          {errors.inventory && <p role="alert" className="mr-auto text-[13px] font-medium text-rose-700">{errors.inventory}</p>}
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" type="submit" form="stock-form" disabled={busy}>
            {busy ? 'Saving…' : submitLabel}
          </Button>
        </div>
      }
    >
      <form id="stock-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        {children}
      </form>
    </Modal>
  );
}
