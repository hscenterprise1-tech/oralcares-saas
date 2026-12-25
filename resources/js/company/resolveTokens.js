/**
 * Turns the raw `tokens.json` into the flat objects the build and the app use.
 *
 * Pure on purpose (no file access), so the Tailwind config, the browser code
 * and the tests all resolve the same file the same way.
 */
const lookup = (palette, ref) => {
  if (ref.startsWith('#')) {
    return ref;
  }

  if (ref === 'white') {
    return palette.white;
  }

  const [family, step] = ref.split('.');
  const value = palette[family]?.[step];

  if (!value) {
    throw new Error(`Company token reference "${ref}" does not exist in the palette.`);
  }

  return value;
};

export function resolveTokens(raw) {
  const color = {};

  for (const [name, ref] of Object.entries(raw.semantic)) {
    color[name] = lookup(raw.palette, ref);
  }

  return {
    palette: raw.palette,
    color,
    status: raw.palette.status,
    font: raw.font,
    fontSize: raw.fontSize,
    fontWeight: raw.fontWeight,
    letterSpacing: raw.letterSpacing,
    spacing: Object.fromEntries(Object.entries(raw.spacing).filter(([key]) => !key.startsWith('_'))),
    radius: raw.radius,
    shadow: raw.shadow,
    zIndex: raw.zIndex,
    motion: raw.motion,
    breakpoints: Object.fromEntries(Object.entries(raw.breakpoints).filter(([key]) => !key.startsWith('_'))),
    icon: raw.icon,
  };
}
