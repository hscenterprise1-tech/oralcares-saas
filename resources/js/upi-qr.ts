import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import { QRCodeSVG } from 'qrcode.react';

/** Printed bills are plain pages; this draws the UPI QR into each placeholder. */
document.querySelectorAll<HTMLElement>('[data-upi-qr]').forEach((box) => {
    createRoot(box).render(createElement(QRCodeSVG, { value: box.dataset.upiQr ?? '', size: 120, title: 'UPI QR code' }));
});
