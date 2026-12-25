import { useState } from 'react';
import { Images } from 'lucide-react';
import { PButton, SectionCard } from '@/clinic/patients/kit';
import { day } from '@/clinic/patients/records';
import { Chips } from '@/clinic/ui/colourful';
import type { Patient360Overview } from '../types';

type Photos = NonNullable<Patient360Overview['before_after']>;
type Photo = Photos['before'][number];

const label = (photo: Photo) => [day(photo.date), photo.teeth.length ? `tooth ${photo.teeth.join(', ')}` : null].filter(Boolean).join(' · ');

/** One side of the comparison, with a choice of picture when there are several. */
function Side({ title, tone, photos }: { title: string; tone: string; photos: Photo[] }) {
  const [id, setId] = useState(String(photos[0]?.id ?? ''));
  const photo = photos.find((row) => String(row.id) === id) ?? photos[0];

  return (
    <figure className="flex min-w-0 flex-col gap-2">
      <div className="relative overflow-hidden rounded-[18px] bg-[#0F172A]">
        <span className={`absolute left-2 top-2 rounded-full px-2.5 py-1 text-[12px] font-bold text-white ${tone}`}>{title}</span>
        {photo ? (
          <a href={photo.url} target="_blank" rel="noopener">
            <img src={photo.url} alt={`${title}: ${photo.name}`} className="aspect-[4/3] w-full object-contain" />
          </a>
        ) : (
          <div className="grid aspect-[4/3] place-items-center px-3 text-center text-[13px] text-white/80">No “{title.toLowerCase()}” photo yet</div>
        )}
      </div>
      {photo && <figcaption className="text-[12.5px] text-[#6E6E73]">{label(photo)}</figcaption>}
      {photos.length > 1 && <Chips label={`${title} photo`} value={String(photo.id)} options={photos.slice(0, 4).map((row) => ({ value: String(row.id), label: label(row) || row.name }))} onChange={setId} />}
    </figure>
  );
}

/** Treatment photos side by side: before on the left, after on the right. */
export function BeforeAfterCard({ photos, onOpenDocs }: { photos: Photos; onOpenDocs?: () => void }) {
  if (photos.before.length === 0 && photos.after.length === 0) {
    return null;
  }

  return (
    <SectionCard title="Before and after" caption="Add more under Documents, choosing “Photo before” or “Photo after”" icon={Images} tone="blue" actions={onOpenDocs ? <PButton variant="small" onClick={onOpenDocs}>View all</PButton> : undefined}>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Side title="Before" tone="bg-[#B45309]" photos={photos.before} />
        <Side title="After" tone="bg-[#047857]" photos={photos.after} />
      </div>
    </SectionCard>
  );
}
