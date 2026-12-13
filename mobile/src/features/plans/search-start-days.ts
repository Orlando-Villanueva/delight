import type { StartDay } from '@/api/plans';

function normalize(text: string) {
  return text.trim().toLowerCase().replace(/\s+/g, ' ').replace(/\s*[-–—]\s*/g, '-');
}

export function searchStartDays(days: StartDay[], query: string): StartDay[] {
  const term = normalize(query);
  if (!term) return days;

  const dayNumber = term.match(/^(?:day\s*)?(\d+)$/);
  if (dayNumber) return days.filter(({ day }) => day === Number(dayNumber[1]));

  const reference = term.match(/^(.+?) (\d+)$/);
  if (!reference) return days.filter(({ label }) => normalize(label).includes(term));

  // Catalog labels group comma-separated chapter ranges by book, separated by semicolons.
  const [, book, chapterText] = reference;
  const chapter = Number(chapterText);
  return days.filter(({ label }) => normalize(label).split(';').some((segment) => {
    const group = segment.trim().match(/^(.+?) (\d[\d, -]*)$/);
    if (!group || !group[1].includes(book)) return false;

    return group[2].split(',').some((range) => {
      const [first, last = first] = range.split('-').map(Number);
      return first <= chapter && chapter <= last;
    });
  }));
}
