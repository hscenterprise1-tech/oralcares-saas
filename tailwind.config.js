import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import ovsTokens from './resources/js/ovs/tokens.generated.js';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import plugin from 'tailwindcss/plugin';
import { resolveTokens } from './resources/js/company/resolveTokens.js';

/*
 * The Company design tokens (Phase 2): one file, `resources/js/company/tokens.json`,
 * is the source of every Company colour, size, shadow, radius, layer and
 * duration. It becomes the `co-*` utilities and the `--co-*` variables below.
 */
const co = resolveTokens(JSON.parse(readFileSync(fileURLToPath(new URL('./resources/js/company/tokens.json', import.meta.url)), 'utf8')));
const kebab = (text) => text.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();
const coColors = {
    navy: co.palette.navy,
    teal: co.palette.teal,
    slate: co.palette.slate,
    success: co.status.success,
    warning: co.status.warning,
    danger: co.status.danger,
    white: co.palette.white,
    ...Object.fromEntries(Object.entries(co.color).map(([name, value]) => [kebab(name), value])),
};
const coVariables = {
    ...Object.fromEntries(Object.entries(co.color).map(([name, value]) => [`--co-${kebab(name)}`, value])),
    ...Object.fromEntries(Object.entries(co.palette.navy).map(([step, value]) => [`--co-navy-${step}`, value])),
    ...Object.fromEntries(Object.entries(co.palette.teal).map(([step, value]) => [`--co-teal-${step}`, value])),
    ...Object.fromEntries(Object.entries(co.palette.slate).map(([step, value]) => [`--co-slate-${step}`, value])),
    ...Object.fromEntries(Object.entries(co.spacing).map(([name, value]) => [`--co-${kebab(name)}`, value])),
    ...Object.fromEntries(Object.entries(co.motion).map(([name, value]) => [`--co-motion-${name}`, value])),
    ...Object.fromEntries(Object.entries(co.shadow).map(([name, value]) => [`--co-shadow-${name}`, value])),
    ...Object.fromEntries(Object.entries(co.radius).map(([name, value]) => [`--co-radius-${name}`, value])),
    ...Object.fromEntries(Object.entries(co.zIndex).map(([name, value]) => [`--co-z-${name}`, String(value)])),
};

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.tsx',
        './resources/js/**/*.ts',
    ],

    theme: {
    	container: {
    		center: true,
    		padding: '2rem',
    		screens: {
    			'2xl': '1400px'
    		}
    	},
    	extend: {
    		fontFamily: {
    			sans: [
    				'Inter',
                    ...defaultTheme.fontFamily.sans
                ],
                display: [
                    'Plus Jakarta Sans',
                    'Outfit',
                    ...defaultTheme.fontFamily.sans
                ],
                mono: [
                    'Geist Mono',
                    'JetBrains Mono',
                    ...defaultTheme.fontFamily.mono
                ],
                ...ovsTokens.fontFamily,
    		},
    		colors: {
                // OVS Generated Tokens
                ...ovsTokens.colors,
                co: coColors,
                // Clinic Portal palette: the CRM visual language's values,
                // owned by the portal (resources/js/clinic) and independent of
                // any OVS token. `secondary` is the smallest text allowed on
                // `canvas`; `muted` passes AA on `surface` only.
                clinic: {
                    canvas: '#F4F6F8',
                    surface: '#FFFFFF',
                    inset: '#EEF1F4',
                    ink: '#0B0B0F',
                    'ink-soft': '#2A2D35',
                    secondary: '#565F73',
                    muted: '#6B7385',
                    border: '#E4E7EC',
                    'border-strong': '#CDD2DA',
                    brand: '#12A0B5',
                    'brand-strong': '#0A7181',
                    'brand-soft': '#E4F5F8',
                    danger: '#B42318',
                    'danger-soft': '#FEF3F2',
                    warning: '#93370D',
                    'warning-soft': '#FFFAEB',
                    success: '#067647',
                    'success-soft': '#ECFDF3',
                    'success-border': '#93EFBE',
                    'warning-border': '#FAD79A',
                    line: '#ECEEF2',
                    // Decorative accents (identity, tabs, highlights), not states.
                    'accent-teal': '#4A9DAB',
                    'accent-teal-soft': '#DFF1F4',
                    'accent-teal-border': '#A2D4DD',
                    'accent-violet': '#8B7FE8',
                    'accent-violet-soft': '#EAE6FD',
                    'accent-violet-border': '#C3BAF6',
                    'accent-coral': '#E8593C',
                    'accent-coral-soft': '#FDE6E0',
                    'accent-coral-text': '#A32E17',
                    'accent-yellow-soft': '#FEF6D8',
                    'accent-yellow-text': '#8A6A05',
                },
                // The rebuilt Clinic Portal (2026-10): navy brand, cyan accent,
                // pastel metric tones (each `-bg` paired with its `-ink`, which
                // passes WCAG AA on it). The `clinic.*` tokens above stay as
                // they are for the protected Login.
                cx: {
                    navy: '#0B1F3A',
                    'navy-800': '#122B4D',
                    'navy-700': '#1C3B66',
                    'navy-soft': '#E9EEF6',
                    cyan: '#0EA5B7',
                    'cyan-strong': '#0B7A88',
                    'cyan-soft': '#E2F6F8',
                    canvas: '#F2F8F8',
                    surface: '#FFFFFF',
                    line: '#E2ECEF',
                    'line-strong': '#CDDDE2',
                    text: '#0F172A',
                    'text-2': '#475467',
                    'text-3': '#5F6B7E',
                    'blue-bg': '#E8F1FD',
                    'blue-ink': '#1D5FA8',
                    'teal-bg': '#E3F6F4',
                    'teal-ink': '#0F6B64',
                    'violet-bg': '#F0ECFE',
                    'violet-ink': '#5B2BC4',
                    'amber-bg': '#FFF3DC',
                    'amber-ink': '#9A4A06',
                    'rose-bg': '#FDECEC',
                    'rose-ink': '#B42318',
                    'green-bg': '#E7F6EC',
                    'green-ink': '#067647',
                    'slate-bg': '#EEF1F5',
                    'slate-ink': '#344054',
                    // The approved dashboard reference (2026-10): sidebar navy, its active blue,
                    // and the four metric accents (blue, teal, purple, orange), each with a tint.
                    'side-from': '#07364F',
                    'side-to': '#0B5C73',
                    'side-active': '#0B7A75',
                    'side-card': '#12366A',
                    // The portal's shell, on the approved Reception dashboard (Front Desk) and intake palette
                    // (2026-10-29): a calm blue-lavender canvas, white surfaces, the dashboard's navy-blue ink,
                    // its greys, hairlines and soft blue tint; the intake's teal for selected states.
                    'nav-bg': '#E8F5F4',
                    // The workspace behind every portal page (the shell only; cards and actions keep their own).
                    'nav-canvas': '#F2F8F8',
                    'nav-hover': '#E8F5F4',
                    'nav-active': '#DBEFEC',
                    'nav-line': '#E0ECEE',
                    'nav-teal': '#14917F',
                    // Teal for small marks and text on the light active surface, dark enough to read (AA).
                    'nav-teal-strong': '#0F6B5F',
                    'nav-ink': '#07364F',
                    'nav-muted': '#64748B',
                    // The hospital teal: the current page in the navigation, and the shell's focus ring.
                    'nav-blue': '#0B7A75',
                    ink: '#102A43',
                    muted: '#64748B',
                    primary: '#0B7A75',
                    'primary-strong': '#085F5B',
                    'primary-soft': '#E8F5F4',
                    'm-blue': '#2F6FDE',
                    'm-blue-bg': '#EFF5FF',
                    'm-blue-ring': '#DCE8FD',
                    'm-teal': '#0E9F87',
                    'm-teal-bg': '#ECF9F5',
                    'm-teal-ring': '#D3F1E8',
                    'm-purple': '#7A4CE0',
                    'm-purple-bg': '#F4F0FF',
                    'm-purple-ring': '#E6DEFD',
                    'm-orange': '#E97A12',
                    'm-orange-bg': '#FFF5EA',
                    'm-orange-ring': '#FDE5CB',
                    'new-case-from': '#0E4F8C',
                    'new-case-to': '#0B3C6E',
                },
                navy: {
    				DEFAULT: '#0A2540',
    				900: '#0A2540',
    			},
    			teal: {
    				DEFAULT: '#00A8B5',
    				400: '#33C8D6',
    				500: '#00A8B5',
    				600: '#00909B',
    				700: '#006C77',
    				50: '#E6F8F9',
    				100: '#CCF0F3',
    			}
    		},
            fontSize: {
                ...ovsTokens.fontSize,
                ...Object.fromEntries(Object.entries(co.fontSize).map(([name, [size, line]]) => [`co-${name}`, [size, { lineHeight: line }]])),
            },
            letterSpacing: Object.fromEntries(Object.entries(co.letterSpacing).map(([name, value]) => [`co-${name}`, value])),
            spacing: {
                ...ovsTokens.spacing,
            },
    		borderRadius: {
    			lg: '16px',
    			md: '12px',
    			sm: '8px',
                xl: '24px',
                ...ovsTokens.borderRadius,
                ...Object.fromEntries(Object.entries(co.radius).map(([name, value]) => [`co-${name}`, value])),
    		},
            backdropBlur: {
                ...ovsTokens.backdropBlur,
            },
            boxShadow: {
                surface: '0 1px 3px rgba(0,0,0,0.02)',
                medium: '0 8px 30px rgba(0,0,0,0.04)',
                floating: '0 20px 40px -10px rgba(0,0,0,0.08)',
                // The clinic's surfaces (the same depths the Company CRM uses, kept here so the clinic owns them).
                'clinic-panel': '0 1px 2px rgba(11,11,15,0.03), 0 10px 30px -14px rgba(11,11,15,0.12)',
                'clinic-card': '0 1px 2px rgba(11,11,15,0.04), 0 6px 18px -10px rgba(11,11,15,0.12)',
                'clinic-lift': '0 2px 6px rgba(11,11,15,0.05), 0 20px 44px -20px rgba(11,11,15,0.20)',
                'clinic-ink': '0 6px 22px -8px rgba(11,11,15,0.45)',
                'cx-card': '0 1px 2px rgba(16,24,40,0.05), 0 14px 28px -22px rgba(15,60,90,0.45)',
                'cx-raised': '0 2px 6px rgba(15,23,42,0.06), 0 18px 40px -18px rgba(15,23,42,0.22)',
                ...ovsTokens.boxShadow,
                ...Object.fromEntries(Object.entries(co.shadow).map(([name, value]) => [`co-${name}`, value])),
                /* The Company calendar's softer, deeper surface, which the owner chose for the whole portal. */
                'ovs-crmPanel': '0 1px 2px rgba(16,24,40,0.04), 0 12px 32px -14px rgba(16,24,40,0.16)',
                'ovs-crmCard': '0 1px 2px rgba(16,24,40,0.04), 0 10px 26px -14px rgba(16,24,40,0.16)',
                'ovs-crmLift': '0 2px 6px rgba(16,24,40,0.05), 0 22px 46px -20px rgba(16,24,40,0.28)',
            },
    		zIndex: Object.fromEntries(Object.entries(co.zIndex).map(([name, value]) => [`co-${name}`, String(value)])),
    		transitionDuration: Object.fromEntries(Object.entries(co.motion).filter(([name]) => name !== "ease").map(([name, value]) => [`co-${name}`, value])),
    		transitionTimingFunction: { "co": co.motion.ease },
    		maxWidth: { "co-content": co.spacing.contentMax },
    		minHeight: { "co-touch": co.spacing.touchTarget },
    		minWidth: { "co-touch": co.spacing.touchTarget },
    		keyframes: {
    			'accordion-down': {
    				from: {
    					height: 0
    				},
    				to: {
    					height: 'var(--radix-accordion-content-height)'
    				}
    			},
    			'accordion-up': {
    				from: {
    					height: 'var(--radix-accordion-content-height)'
    				},
    				to: {
    					height: 0
    				}
    			},
    			shimmer: {
    				'100%': {
    					transform: 'translateX(100%)'
    				}
    			}
    		},
    		animation: {
    			'accordion-down': 'accordion-down 0.2s ease-out',
    			'accordion-up': 'accordion-up 0.2s ease-out'
    		}
    	}
    },

    plugins: [
        forms,
        require("tailwindcss-animate"),
        /* The Company tokens as CSS variables, for the few places a class cannot reach (inline SVG, the legacy bridge). */
        plugin(({ addBase }) => {
            addBase({ ":root": coVariables });
        }),
    ],
};
