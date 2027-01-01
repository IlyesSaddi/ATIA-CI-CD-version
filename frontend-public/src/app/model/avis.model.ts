export type AvisStatut = 'PUBLISHED' | 'HIDDEN';

export class Avis {
  id?: number;
  contenu: string = '';
  commentaire?: string;
  dateAvis?: string;
  note: number = 0;
  statut: AvisStatut = 'PUBLISHED';
  membre?: { id: number; nom?: string; prenom?: string; email?: string };
  evenement?: { id: number; titre?: string; date?: string; lieu?: string; image?: any; imageStr?: string; imageId?: number };
  authorId?: number | null;
  authorName?: string | null;
  eventId?: number | null;
  eventTitle?: string | null;
}

export interface AvisItem {
  id: number;
  eventId: number;
  eventTitle: string;
  eventDate?: string;
  authorId: number;
  authorName: string;
  authorInitials: string;
  content: string;
  note: number;
  dateAvis: string;
  statut: AvisStatut;
}

export interface AvisParEvenement {
  eventId: number;
  eventTitle: string;
  eventDate?: string;
  averageRating: number;
  reviewCount: number;
  items: AvisItem[];
}