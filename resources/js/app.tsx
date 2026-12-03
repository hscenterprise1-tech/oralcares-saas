import { StrictMode } from 'react';
import './bootstrap';
import '../css/app.css';

import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import type { VisitOptions } from '@inertiajs/core';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { GlobalProvider } from './contexts/GlobalProvider';

const appName = window.document.getElementsByTagName('title')[0]?.innerText || 'OralCares';

const pages = import.meta.glob<any>('./pages/**/*.tsx');

/*
 * The Clinic Portal's old frontend was removed for a rebuild. The server still
 * answers every Clinic route (same permissions, same data); a Clinic page with
 * no file yet renders the one placeholder instead of failing. Other portals
 * resolve exactly as before.
 */
const CLINIC_PAGE = /^Clinic(Portal)?\//;

const pathOf = (url: string) => new URL(url, window.location.origin).pathname;

/*
 * Choosing a tab, a filter, a date or a page number, or saving something, on a
 * Company screen leaves the screen where it is: nothing is rebuilt, the scroll
 * does not jump and no loading bar runs. Going to a different page behaves as
 * before.
 */
function keepPageInPlace(href: string, options: VisitOptions): VisitOptions {
    const here = window.location.pathname;

    if (!here.startsWith('/company') || options.prefetch) {
        return {};
    }

    if ((options.method ?? 'get') === 'get') {
        return pathOf(href) === here ? { preserveState: true, preserveScroll: true, showProgress: false } : {};
    }

    /* A save that comes back to this page keeps its scroll; one that moves on starts at the top. */
    return options.preserveScroll ? {} : { preserveScroll: (page) => pathOf(page.url) === here };
}

createInertiaApp({
    /* Most pages already end their title with the product name; it is not said twice. */
    title: (title) => (!title ? appName : title.endsWith(appName) ? title : `${title} - ${appName}`),
    resolve: (name) => {
        const path = `./pages/${name}.tsx`;

        return resolvePageComponent(!(path in pages) && CLINIC_PAGE.test(name) ? './pages/ClinicPortal/Unavailable.tsx' : path, pages);
    },
    setup({ el, App, props }) {
        const root = createRoot(el!);
        root.render(
            <StrictMode>
                <GlobalProvider>
                    <App {...props} />
                </GlobalProvider>
            </StrictMode>
        );
    },
    progress: {
        color: '#2563eb', // Blue-600
    },
    defaults: {
        visitOptions: keepPageInPlace,
        /* A link hovered a moment before it is clicked opens at once. */
        prefetch: { cacheFor: '10s', hoverDelay: 50 },
    },
});

/*
 * The other Company pages are fetched once the first is on screen, so opening
 * one never waits for its code. One at a time, so the page being read is never
 * kept waiting behind the ones that might be.
 */
async function warmCompanyPages(): Promise<void> {
    for (const [path, load] of Object.entries(pages)) {
        if (path.startsWith('./pages/Company/')) {
            await load().catch(() => undefined);
        }
    }
}

if (window.location.pathname.startsWith('/company') && !window.location.pathname.startsWith('/company/login')) {
    window.addEventListener('load', () => setTimeout(() => void warmCompanyPages(), 3000), { once: true });
}
