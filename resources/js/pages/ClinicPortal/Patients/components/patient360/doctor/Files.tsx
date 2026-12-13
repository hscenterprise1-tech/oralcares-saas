import type { Patient360Props } from '../types';
import { DentalView } from '../v2/zones/ClinicalZone';
import { DocsZone } from '../v2/zones/DocsZone';
import { TimelineZone } from '../v2/zones/TimelineZone';
import { SubTabs } from './kit';
import { sectionOpen } from './record';

/* Files & Timeline: X-rays and photos, documents with consent and reports, and everything that happened, in order. */

export type FilesPart = 'images' | 'documents' | 'timeline';

export function Files({ props, part, setPart }: { props: Patient360Props; part: string | null; setPart: (part: string) => void }) {
  const dental = sectionOpen(props, 'dental') ? props.endpoints.dental : null;
  const docs = ['documents', 'consents', 'investigations'].filter((key) => sectionOpen(props, key));
  const options = (
    [
      ['images', 'X-rays & photos', Boolean(dental)],
      ['documents', 'Documents & consent', docs.length > 0],
      ['timeline', 'Timeline', sectionOpen(props, 'timeline')],
    ] as const
  ).flatMap(([key, label, shown]) => (shown ? [[key, label] as [FilesPart, string]] : []));
  const current = options.find(([key]) => key === part)?.[0] ?? options[0]?.[0] ?? null;

  return (
    <div className="space-y-3">
      {current && <SubTabs options={options} value={current} onChange={setPart} />}
      {current === 'images' && dental && <DentalView endpoint={dental} parts={['imaging']} emptyTitle="X-rays and photos" empty="No X-ray or photo is on this patient’s record yet." />}
      {current === 'documents' && <DocsZone props={props} sections={docs} />}
      {current === 'timeline' && <TimelineZone props={props} sections={['timeline']} />}
    </div>
  );
}
