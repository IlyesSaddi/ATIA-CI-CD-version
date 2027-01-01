import { Avis, AvisItem, AvisParEvenement } from '../model/avis.model';

export function normalizeText(value: string | null | undefined): string {
  return (value ?? '')
    .toString()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .trim();
}

export function getInitials(name: string | null | undefined): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  if (parts.length >= 2) {
    return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
  }
  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase();
  }
  return '?';
}

export function toAvisItem(avis: Avis): AvisItem {
  const author = avis.membre;
  const authorId = Number(
    avis.authorId ??
      author?.id ??
      (avis as any).membreId ??
      0
  );
  const authorName =
    avis.authorName?.trim() ||
    `${author?.prenom ?? ''} ${author?.nom ?? ''}`.trim() ||
    (authorId > 0 ? `Membre ${authorId}` : 'Membre inconnu');

  const event = avis.evenement;
  const eventId = Number(
    avis.eventId ??
      event?.id ??
      (avis as any).evenementId ??
      0
  );
  const eventTitle =
    avis.eventTitle?.trim() ||
    event?.titre?.trim() ||
    (avis as any).evenementTitre?.trim() ||
    (eventId > 0 ? `Événement ${eventId}` : 'Événement inconnu');
  const eventDate =
    event?.date ??
    (avis as any).evenementDate ??
    (avis as any).eventDate ??
    undefined;

  return {
    id: Number(avis.id ?? 0),
    eventId,
    eventTitle,
    eventDate,
    authorId,
    authorName,
    authorInitials: getInitials(authorName),
    content: avis.contenu ?? avis.commentaire ?? '',
    note: Math.max(0, Math.min(5, Number(avis.note ?? 0))),
    dateAvis: avis.dateAvis ?? '',
    statut: avis.statut === 'HIDDEN' ? 'HIDDEN' : 'PUBLISHED',
  };
}

export function averageRating(items: AvisItem[]): number {
  if (items.length === 0) return 0;
  const sum = items.reduce((total, item) => total + (Number(item.note) || 0), 0);
  return Math.round((sum / items.length) * 10) / 10;
}

function timestamp(value?: string): number {
  if (!value) return 0;
  const time = new Date(value).getTime();
  return Number.isNaN(time) ? 0 : time;
}

export function groupAvisParEvenement(items: AvisItem[]): AvisParEvenement[] {
  const grouped = new Map<number, AvisItem[]>();

  for (const item of items) {
    const list = grouped.get(item.eventId) ?? [];
    list.push(item);
    grouped.set(item.eventId, list);
  }

  return Array.from(grouped.entries())
    .map(([eventId, items]) => {
      const sorted = [...items].sort((a, b) => timestamp(b.dateAvis) - timestamp(a.dateAvis));
      return {
        eventId,
        eventTitle: sorted[0].eventTitle,
        eventDate: sorted[0].eventDate,
        averageRating: averageRating(sorted),
        reviewCount: sorted.length,
        items: sorted,
      };
    })
    .sort((a, b) => timestamp(b.eventDate) - timestamp(a.eventDate));
}

export function filterAvisParEvenement(
  groups: AvisParEvenement[],
  search: string,
  minNote: number
): AvisParEvenement[] {
  const query = normalizeText(search);

  return groups
    .map(group => {
      const items = group.items.filter(item => {
        if (minNote > 0 && item.note < minNote) return false;
        if (!query) return true;
        return (
          normalizeText(item.authorName).includes(query) ||
          normalizeText(item.eventTitle).includes(query)
        );
      });

      if (items.length === 0) return null;

      return {
        ...group,
        averageRating: averageRating(items),
        reviewCount: items.length,
        items,
      };
    })
    .filter((group): group is AvisParEvenement => group !== null);
}