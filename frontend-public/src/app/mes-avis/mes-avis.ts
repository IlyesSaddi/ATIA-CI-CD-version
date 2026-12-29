import { ChangeDetectorRef, Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterModule } from '@angular/router';
import { forkJoin } from 'rxjs';
import { MembreHeader } from '../membre-header/membre-header';
import { MembreMenu } from '../membre-menu/membre-menu';
import { AvisService } from '../services/avis-service';
import { MembreService } from '../services/membre-service';
import { EvenementService } from '../services/evenement-service';
import { Evenement } from '../model/evenement.model';
import { Avis } from '../model/avis.model';

type AvisTab = 'mes' | 'tous';

@Component({
  selector: 'app-mes-avis',
  standalone: true,
  imports: [CommonModule, FormsModule, RouterModule, MembreHeader, MembreMenu],
  templateUrl: './mes-avis.html',
  styleUrl: './mes-avis.css',
})
export class MesAvis implements OnInit {

  tab: AvisTab = 'mes';
  avisList: Avis[] = [];
  tousAvis: Avis[] = [];
  evenements: Evenement[] = [];
  evenementFiltre: number | null = null;

  showForm = false;
  formEvenementId: number | null = null;
  formNote = 0;
  formCommentaire = '';
  envoiEnCours = false;
  message = '';
  erreur = '';

  editingId: number | null = null;
  editingNote = 0;
  editingCommentaire = '';
  suppressionId: number | null = null;

  membreId: number | null = null;

  constructor(
    private avisService: AvisService,
    private membreService: MembreService,
    private evenementService: EvenementService,
    private route: ActivatedRoute,
    private cd: ChangeDetectorRef
  ) {}

  ngOnInit(): void {
    this.membreId = this.membreService.getMembreId();
    if (!this.membreId) return;

    this.route.queryParamMap.subscribe(params => {
      const raw = params.get('evenementId');
      if (raw) {
        const id = Number(raw);
        if (id > 0) {
          this.formEvenementId = id;
          this.showForm = true;
        }
      }
    });

    forkJoin({
      mes: this.avisService.getAvisByMembre(this.membreId),
      tous: this.avisService.getAvis(),
      evenements: this.evenementService.listeEvenements(),
    }).subscribe({
      next: ({ mes, tous, evenements }) => {
        this.avisList = mes ?? [];
        this.tousAvis = tous ?? [];
        this.evenements = evenements ?? [];
        if (this.evenementFiltre !== null && !this.evenements.some(e => e.id === this.evenementFiltre)) {
          this.evenementFiltre = null;
        }
        if (this.formEvenementId !== null && !this.evenements.some(e => e.id === this.formEvenementId)) {
          this.formEvenementId = null;
        }
        this.cd.detectChanges();
      },
      error: () => {
        this.erreur = 'Impossible de charger vos avis pour le moment.';
      },
    });
  }

  get tousAvisFiltres(): Avis[] {
    if (!this.evenementFiltre) return this.tousAvis;
    return this.tousAvis.filter(a => a.evenementId === this.evenementFiltre);
  }

  setTab(tab: AvisTab): void {
    this.tab = tab;
    this.erreur = '';
    this.message = '';
  }

  openForm(preselectId?: number | null): void {
    this.showForm = true;
    this.formEvenementId = preselectId ?? null;
    this.formNote = 0;
    this.formCommentaire = '';
    this.erreur = '';
    this.message = '';
  }

  closeForm(): void {
    this.showForm = false;
    this.formNote = 0;
    this.formCommentaire = '';
    this.erreur = '';
  }

  startNewReview(evenementId?: number | null): void {
    this.tab = 'mes';
    this.openForm(evenementId ?? null);
  }

  submitForm(): void {
    if (this.envoiEnCours) return;
    if (!this.formEvenementId) {
      this.erreur = 'Veuillez choisir un événement.';
      return;
    }
    if (this.formNote < 1 || this.formNote > 5) {
      this.erreur = 'Veuillez choisir une note entre 1 et 5.';
      return;
    }
    if (!this.formCommentaire.trim()) {
      this.erreur = 'Veuillez écrire un commentaire.';
      return;
    }

    this.envoiEnCours = true;
    this.erreur = '';
    this.message = '';

    this.avisService.ajouterAvis(this.formEvenementId, this.formNote, this.formCommentaire.trim()).subscribe({
      next: () => {
        this.envoiEnCours = false;
        this.showForm = false;
        this.formNote = 0;
        this.formCommentaire = '';
        this.message = 'Avis publié avec succès.';
        this.reload();
      },
      error: (err) => {
        this.envoiEnCours = false;
        this.erreur = this.errorMessage(err, "Impossible de publier votre avis.");
      },
    });
  }

  startEdit(avis: Avis): void {
    this.editingId = avis.id ?? null;
    this.editingNote = avis.note ?? 0;
    this.editingCommentaire = avis.commentaire ?? '';
    this.tab = 'mes';
    this.erreur = '';
    this.message = '';
  }

  cancelEdit(): void {
    this.editingId = null;
    this.editingNote = 0;
    this.editingCommentaire = '';
  }

  saveEdit(avis: Avis): void {
    if (!this.editingId) return;
    if (this.editingNote < 1 || this.editingNote > 5) {
      this.erreur = 'Veuillez choisir une note entre 1 et 5.';
      return;
    }
    if (!this.editingCommentaire.trim()) {
      this.erreur = 'Veuillez écrire un commentaire.';
      return;
    }

    this.erreur = '';
    this.avisService.modifierAvis(this.editingId, this.editingNote, this.editingCommentaire.trim()).subscribe({
      next: () => {
        avis.note = this.editingNote;
        avis.commentaire = this.editingCommentaire.trim();
        this.editingId = null;
        this.editingNote = 0;
        this.editingCommentaire = '';
        this.message = 'Avis modifié avec succès.';
      },
      error: (err) => {
        this.erreur = this.errorMessage(err, "Impossible de modifier votre avis.");
      },
    });
  }

  confirmSupprimer(id: number): void {
    this.suppressionId = id;
  }

  cancelSupprimer(): void {
    this.suppressionId = null;
  }

  supprimer(id: number): void {
    this.avisService.supprimerAvis(id).subscribe({
      next: () => {
        this.avisList = this.avisList.filter(a => a.id !== id);
        this.tousAvis = this.tousAvis.filter(a => a.id !== id);
        this.suppressionId = null;
        this.message = 'Avis supprimé.';
      },
      error: (err) => {
        this.suppressionId = null;
        this.erreur = this.errorMessage(err, "Impossible de supprimer votre avis.");
      },
    });
  }

  reload(): void {
    if (!this.membreId) return;
    forkJoin({
      mes: this.avisService.getAvisByMembre(this.membreId),
      tous: this.avisService.getAvis(),
    }).subscribe({
      next: ({ mes, tous }) => {
        this.avisList = mes ?? [];
        this.tousAvis = tous ?? [];
        this.cd.detectChanges();
      },
      error: () => {},
    });
  }

  private errorMessage(err: any, fallback: string): string {
    const msg = err?.error?.message ?? err?.error?.detail ?? err?.message;
    return typeof msg === 'string' && msg.trim() ? msg : fallback;
  }

  getInitials(membre?: Avis['membre']): string {
    if (!membre) return '?';
    const a = (membre.prenom ?? '').charAt(0);
    const b = (membre.nom ?? '').charAt(0);
    return (a + b).toUpperCase() || '?';
  }

  getMemberName(membre?: Avis['membre']): string {
    return [membre?.prenom, membre?.nom].filter(Boolean).join(' ') || 'Membre';
  }

  formatDate(date?: string): string {
    if (!date) return '';
    return new Date(date).toLocaleDateString('fr-TN', { day: 'numeric', month: 'long', year: 'numeric' });
  }
}