/**
 * One palette for the Company portal's content.
 *
 * Phase 2 (decision A) set the content to Navy, Teal and Slate with the three
 * status colours — green for good, amber for watch, red for bad. The Company
 * pages still pass a rainbow of hues to cards, tiles and chips (indigo, violet,
 * blue, cyan, pink…), a hundred pages' worth, as hex literals and `hue` props.
 *
 * Rather than rewrite every call site, the shared card, tile and chip helpers
 * pass the hue through `brandHue`. A hue in the cool half of the wheel — blue,
 * indigo, violet, purple, magenta — is replaced by the nearest brand colour;
 * everything else is left alone: green, amber, orange and red keep their
 * meaning, and a CSS `var(…)` (the module accent, which the content scope has
 * already set to navy) is never touched.
 *
 * Content only. The header navigation and the floating rail do not call this,
 * so the locked shell keeps its own colours.
 */

/** Navy 600 for blues, Teal 700 for violets and magentas, Teal 600 for cyans. */
const NAVY = '#235496';
const TEAL = '#0B6B76';
const TEAL_LIGHT = '#0E8793';

function hueAngle(hex: string): number | null {
  const value = hex.replace('#', '');

  if (!/^[0-9a-fA-F]{6}$/.test(value)) {
    return null;
  }

  const r = parseInt(value.slice(0, 2), 16) / 255;
  const g = parseInt(value.slice(2, 4), 16) / 255;
  const b = parseInt(value.slice(4, 6), 16) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const delta = max - min;

  /* Greys and slates carry no hue to replace. */
  if (delta < 0.08) {
    return null;
  }

  let angle: number;

  if (max === r) {
    angle = ((g - b) / delta) % 6;
  } else if (max === g) {
    angle = (b - r) / delta + 2;
  } else {
    angle = (r - g) / delta + 4;
  }

  angle *= 60;

  return angle < 0 ? angle + 360 : angle;
}

/**
 * The three brand colours are already the answer. Without this, Teal 700 (hue 186°) sat in the
 * cyan band and came back as Teal 600, so a hue that had been migrated to a brand token was
 * lightened a second time and a tile that read 6:1 against white text dropped to 4.4:1.
 */
const BRAND_COLOURS = [NAVY, TEAL, TEAL_LIGHT].map((colour) => colour.toLowerCase());

/** The brand colour for a decorative cool hue; any other colour comes back unchanged. */
export function brandHue(hue: string): string {
  if (BRAND_COLOURS.includes(hue.toLowerCase())) {
    return hue;
  }

  const angle = hueAngle(hue);

  if (angle === null) {
    return hue;
  }

  if (angle >= 185 && angle < 200) {
    return TEAL_LIGHT;
  }

  if (angle >= 200 && angle < 260) {
    return NAVY;
  }

  if (angle >= 260 && angle < 335) {
    return TEAL;
  }

  return hue;
}
