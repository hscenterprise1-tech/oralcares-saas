/**
 * The colours the Company portal is painted with.
 *
 * One list, so a page that takes a colour automatically and a page that picks
 * one by hand come from the same family: soft washes of blue, violet, teal,
 * green, amber, pink and coral.
 */
export const CRM_HUES = ['#235496', '#235496', '#0E8793', '#2FA96B', '#E0932E', '#0B6B76', '#EF6F4E'] as const;

/**
 * The same colour for the same thing, every time.
 *
 * A number picks by position, so neighbours in a row differ; a string (a title,
 * a name) picks by its letters, so it keeps its colour between visits.
 */
export function hueFor(seed: string | number): string {
  const index = typeof seed === 'number'
    ? Math.abs(Math.trunc(seed))
    : [...seed].reduce((sum, char) => sum + char.charCodeAt(0), 0);

  return CRM_HUES[index % CRM_HUES.length];
}
