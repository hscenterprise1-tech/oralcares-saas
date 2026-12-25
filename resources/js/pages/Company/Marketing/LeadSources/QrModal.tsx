import React, { useRef } from 'react';
import { QRCodeCanvas, QRCodeSVG } from 'qrcode.react';
import { Download } from 'lucide-react';
import { CrmButton, CrmModal } from '@/pages/Company/design';

/** Pixels in the downloaded picture: enough to print at A5 and stay sharp. */
const PRINT_SIZE = 1024;

const fileName = (source: { id: number; name: string }, extension: string) => {
  const slug = source.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

  return `qr-${slug || `source-${source.id}`}.${extension}`;
};

const save = (href: string, name: string) => {
  const link = document.createElement('a');
  link.href = href;
  link.download = name;
  link.click();
};

/**
 * A lead source's link as a QR code, to print on a brochure or an expo stall.
 *
 * Scanning it opens the same WhatsApp chat as the copied link, with the source's
 * message ready, so a lead from the brochure is counted against the brochure.
 */
export function QrModal({
  source,
  onClose,
}: {
  source: { id: number; name: string; message: string; link: string; is_active: boolean } | null;
  onClose: () => void;
}) {
  const canvas = useRef<HTMLCanvasElement>(null);
  const svg = useRef<SVGSVGElement>(null);

  const downloadPng = () => {
    if (source && canvas.current) {
      save(canvas.current.toDataURL('image/png'), fileName(source, 'png'));
    }
  };

  const downloadSvg = () => {
    if (! source || ! svg.current) return;

    const markup = new XMLSerializer().serializeToString(svg.current);
    const url = URL.createObjectURL(new Blob([markup], { type: 'image/svg+xml' }));
    save(url, fileName(source, 'svg'));
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  };

  return (
    <CrmModal
      open={source !== null}
      onClose={onClose}
      size="sm"
      title={source ? `QR code — ${source.name}` : 'QR code'}
      description="Print it on a brochure, a card or your expo stall."
      footer={
        <>
          <CrmButton icon={Download} onClick={downloadSvg}>
            SVG for a printer
          </CrmButton>
          <CrmButton tone="primary" icon={Download} onClick={downloadPng}>
            Download PNG
          </CrmButton>
        </>
      }
    >
      {source && (
        <div className="flex flex-col items-center gap-3">
          {! source.is_active && (
            <p className="w-full rounded-2xl bg-ovs-crm-accent-coral-soft px-4 py-2.5 text-[12.5px] text-ovs-crm-accent-coral-text">
              This source is off: a scan still opens WhatsApp, but the chat will not be counted for it.
            </p>
          )}

          {/* The colour frames the code; the code itself stays black on white, which cameras read best. */}
          <div className="flex w-full justify-center rounded-[24px] bg-gradient-to-br from-[#CDEBD9] via-[#E3EAF4] to-[#E3EAF4] p-4">
            <div className="rounded-[20px] bg-white p-2 shadow-ovs-crmPanel">
              <QRCodeSVG
                ref={svg}
                value={source.link}
                size={224}
                level="M"
                /* Four modules of white is the standard quiet zone; the SVG is printed as it is. */
                marginSize={4}
                title={`QR code for ${source.name}`}
              />
            </div>
          </div>

          <div className="w-full text-center text-[12.5px] text-ovs-crm-text-secondary">
            <p>Opens your WhatsApp chat with this ready to send:</p>
            <p className="mt-1.5 rounded-[16px] rounded-br-[4px] bg-[#D9FDD3] px-4 py-2.5 font-medium text-[#0B3D1E]">{source.message}</p>
            <p className="mt-1.5">Scan it with your phone once before printing.</p>
          </div>

          <QRCodeCanvas ref={canvas} value={source.link} size={PRINT_SIZE} level="M" marginSize={4} className="hidden" aria-hidden="true" />
        </div>
      )}
    </CrmModal>
  );
}
