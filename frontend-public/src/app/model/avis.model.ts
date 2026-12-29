export class Avis {
  id?: number;
  evenementId?: number;
  evenement?: {
    id: number;
    titre?: string;
    date?: string;
    lieu?: string;
    type?: string;
    imageStr?: string;
  };
  membreId?: number;
  membre?: {
    id: number;
    nom?: string;
    prenom?: string;
    role?: string;
    statutMembre?: string;
    email?: string | null;
  };
  note?: number;
  commentaire?: string;
  statut?: string;
  createdAt?: string;
  updatedAt?: string;
}