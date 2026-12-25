/**
 * Rows of cards that line up: every card in a row is the same width and, in a grid with equal-height rows, the same
 * height; a last row with fewer cards shares the width between them, so no row ends in a gap and no card sits alone at
 * half width. Sixty columns from a tablet up (so a row of 1 to 6 cards divides evenly), two on a phone (an odd last
 * card then takes the whole row).
 */

const MD: Record<number, string> = {
  1: 'md:col-[span_60_/_span_60]',
  2: 'md:col-[span_30_/_span_30]',
  3: 'md:col-[span_20_/_span_20]',
  4: 'md:col-[span_15_/_span_15]',
  5: 'md:col-[span_12_/_span_12]',
  6: 'md:col-[span_10_/_span_10]',
};
const XL: Record<number, string> = {
  1: 'xl:col-[span_60_/_span_60]',
  2: 'xl:col-[span_30_/_span_30]',
  3: 'xl:col-[span_20_/_span_20]',
  4: 'xl:col-[span_15_/_span_15]',
  5: 'xl:col-[span_12_/_span_12]',
  6: 'xl:col-[span_10_/_span_10]',
};

/** The grid every such list uses. */
export const BALANCED_GRID = 'grid auto-rows-fr grid-cols-2 gap-3 md:grid-cols-[repeat(60,minmax(0,1fr))]';

/**
 * How many cards go in a row, by how many there are. A card on a tablet or wider is a wide, short one (icon beside the
 * figure), so a desktop takes up to five across and a tablet three, and the rows come out even.
 */
function perRow(count: number, wide: boolean): number {
  if (count <= 3) {
    return count;
  }
  if (!wide) {
    return 3;
  }
  if (count <= 5) {
    return count;
  }

  return count <= 8 ? 4 : 5;
}

/** The column span of each of `count` cards, for a tablet and for a wide desktop. */
function spans(count: number, wide: boolean, map: Record<number, string>): string[] {
  const per = Math.max(1, perRow(count, wide));
  const rows = Math.ceil(count / per);
  const base = Math.floor(count / rows);
  const extra = count % rows;
  const result: string[] = [];
  for (let row = 0; row < rows; row++) {
    const size = base + (row < extra ? 1 : 0);
    for (let i = 0; i < size; i++) {
      result.push(map[size] ?? map[1]);
    }
  }

  return result;
}

/** The classes of each card: its place on a phone (an odd last one takes the row) and from a tablet up. */
export function balancedCells(count: number): string[] {
  const md = spans(count, false, MD);
  const xl = spans(count, true, XL);

  return Array.from({ length: count }, (_, index) => [count % 2 === 1 && index === count - 1 ? 'col-span-2' : '', md[index], xl[index]].filter(Boolean).join(' '));
}
