import raw from './tokens.json';
import { resolveTokens } from './resolveTokens.js';

/**
 * The Company design tokens, resolved. Components use the Tailwind `co-*`
 * classes and the `--co-*` variables first; this object is for the few places
 * that need a value in code (a chart series, an inline SVG fill).
 */
export const tokens = resolveTokens(raw);

/** A status tone's colours: success, warning or danger. */
export const statusColors = tokens.status;
