import { CommonModule } from '@angular/common';
import { Component, ChangeDetectorRef, OnInit } from '@angular/core';
import {
  FormBuilder,
  FormGroup,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { ActivatedRoute, Router, RouterModule } from '@angular/router';
import { forkJoin } from 'rxjs';
import { AvisReviewCard } from '../avis-review-card/avis-review-card';
import { AvisStarRating } from '../avis-star-rating/avis-star-rating';
import { ConfirmDialog } from '../confirm-dialog/confirm-dialog';
import { AvisItem, AvisParEvenement } from '../model/avis.model';
import { Evenement } from '../model/evenement.model';
import { AvisService } from '../services/avis-service';
import { MembreService } from '../services/membre-service';
import { EvenementService } from '../services/evenement-service';
import { MembreHeader } from '../membre-header/membre-header';
import { MembreMenu } from '../membre-menu/membre-menu';
import { groupAvisParEvenement, toAvisItem } from '../avis/avis-utils';

@Component({
  selector: 'app-mes-avis',
  standalone: true,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    RouterModule,
    MembreHeader,
    MembreMenu,
    AvisReviewCard,
    AvisStarRating,
    ConfirmDialog,
  ],
  templateUrl: './mes-avis.html',
  styleUrl: './mes-avis.css',
})
export class MesAvis implements OnInit {
  avisItems: AvisItem[] = [];
  groupedAvis: AvisParEvenement[] = [];
  evenements: Evenement[] = [];

  form: FormGroup;
  loading = true;
  submitting = false;
  submitted = false;
  errorMessage = '';
  successMessage = '';
  canRetry = false;

  editingId: number | null = null;
  editingContenu = '';

  pendingDeleteId: number | null = null;
  confirmVisible = false;
  confirmTitle = 'Supprimer cet avis ?';
  confirmMessage = '';
  confirmLabel = 'Supprimer';
  confirmDanger = true;

  currentMembreId: number | null = null;
  currentPrefillEventId: number | null = null;
  prefilledEventId: number | null = null;
  expandedEventIds = new Set<number>();

  constructor(
    private avisService: AvisService,
    private membreService: MembreService,
    private evenementService: EvenementService,
    private route: ActivatedRoute,
    private router: Router,
    private fb: FormBuilder,
    private cd: ChangeDetectorRef
  ) {
    this.form = this.fb.group({
      evenementId: [null as number | null, [Validators.required]],
      note: [0, [Validators.required, Validators.min(1), Validators.max(5)]],
      contenu: ['', [Validators.required, Validators.maxLength(2000)]],
    });
  }

  ngOnInit(): void {
    const membreId = this.membreService.getMembreId();
    if (!membreId) {
      this.router.navigate(['/espace-membre']);
      return;
    }

    this.currentMembreId = membreId;
    const rawEventId = Number(this.route.snapshot.queryParamMap.get('eventId'));
    this.currentPrefillEventId =
      Number.isFinite(rawEventId) && rawEventId > 0 ? rawEventId : null;

    this.loadData(membreId, this.currentPrefillEventId);
  }

  private loadData(membreId: number, prefillEventId: number | null): void {
    this.loading = true;
    this.canRetry = false;
    this.errorMessage = '';
    this.successMessage = '';

    forkJoin({
      avis: this.avisService.getAvisByMembre(membreId),
      evenements: this.evenementService.listeEvenements(),
    }).subscribe({
      next: ({ avis, evenements }) => {
        this.evenements = [...evenements].sort(
          (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime()
        );
        this.avisItems = avis.map(toAvisItem);
        this.groupedAvis = groupAvisParEvenement(this.avisItems);
        this.ensureDefaultExpanded();

        if (prefillEventId) {
          const event = this.evenements.find(e => e.id === prefillEventId);
          if (event) {
            const eventId = Number(event.id);
            if (eventId > 0) {
              this.form.controls['evenementId'].setValue(eventId);
              this.prefilledEventId = eventId;
            } else {
              this.errorMessage =
                "L'événement demandé est introuvable. Veuillez sélectionner un événement.";
              this.canRetry = false;
            }
          } else {
            this.errorMessage =
              "L'événement demandé est introuvable. Veuillez sélectionner un événement.";
            this.canRetry = false;
          }
        }

        this.loading = false;
        this.cd.detectChanges();
      },
      error: () => {
        this.loading = false;
        this.canRetry = true;
        this.errorMessage =
          'Impossible de charger vos avis et les événements. Vérifiez votre connexion.';
        this.cd.detectChanges();
      },
    });
  }

  retryLoad(): void {
    if (!this.currentMembreId) return;
    this.loadData(this.currentMembreId, this.currentPrefillEventId);
  }

  private ensureDefaultExpanded(): void {
    if (this.groupedAvis.length > 0 && this.expandedEventIds.size === 0) {
      this.expandedEventIds.add(this.groupedAvis[0].eventId);
    }
  }

  isEventExpanded(eventId: number): boolean {
    return this.expandedEventIds.has(eventId);
  }

  toggleEvent(eventId: number): void {
    if (this.expandedEventIds.has(eventId)) {
      this.expandedEventIds.delete(eventId);
    } else {
      this.expandedEventIds.add(eventId);
    }
  }

  get selectedEvent(): Evenement | undefined {
    const id = Number(this.form.controls['evenementId'].value);
    return this.evenements.find(e => e.id === id);
  }

  get contenuLength(): number {
    return String(this.form.controls['contenu'].value ?? '').length;
  }

  roundRating(value: number): number {
    return Math.round(value);
  }

  submitAvis(): void {
    if (this.submitting) return;

    this.submitted = true;
    this.form.markAllAsTouched();

    if (this.form.invalid) return;

    const membreId = this.membreService.getMembreId();
    const evenementId = Number(this.form.controls['evenementId'].value);
    const note = Number(this.form.controls['note'].value);
    const contenu = String(this.form.controls['contenu'].value ?? '').trim();

    if (!membreId || !evenementId || note < 1 || !contenu) {
      this.errorMessage = 'Veuillez remplir tous les champs obligatoires.';
      return;
    }

    this.submitting = true;
    this.errorMessage = '';
    this.successMessage = '';

    this.avisService.ajouterAvis(contenu, membreId, evenementId, note).subscribe({
      next: () => {
        this.submitting = false;
        this.submitted = false;
        this.form.reset({ evenementId: null, note: 0, contenu: '' });
        this.form.markAsPristine();
        this.form.markAsUntouched();
        this.submitted = false;
        this.prefilledEventId = null;
        this.expandedEventIds.add(evenementId);
        this.successMessage = 'Votre avis a été publié avec succès.';
        this.reloadReviews(membreId);
      },
      error: err => {
        this.submitting = false;
        this.errorMessage =
          err?.status === 403
            ? 'Vous devez être connecté pour publier un avis.'
            : 'Impossible de publier votre avis. Veuillez réessayer.';
      },
    });
  }

  private reloadReviews(membreId: number): void {
    this.avisService.getAvisByMembre(membreId).subscribe({
      next: avis => {
        this.avisItems = avis.map(toAvisItem);
        this.groupedAvis = groupAvisParEvenement(this.avisItems);
        this.cd.detectChanges();
      },
      error: () => {
        this.errorMessage = 'Avis publié, mais impossible de recharger la liste.';
      },
    });
  }

  startEdit(avis: AvisItem): void {
    this.editingId = avis.id;
    this.editingContenu = avis.content;
  }

  cancelEdit(): void {
    this.editingId = null;
    this.editingContenu = '';
  }

  saveEdit(avis: AvisItem): void {
    const contenu = this.editingContenu.trim();
    if (!contenu) return;

    this.avisService.modifierAvis(avis.id, contenu).subscribe({
      next: () => {
        this.avisItems = this.avisItems.map(item =>
          item.id === avis.id ? { ...item, content: contenu } : item
        );
        this.groupedAvis = groupAvisParEvenement(this.avisItems);
        this.editingId = null;
        this.editingContenu = '';
        this.successMessage = 'Avis modifié avec succès.';
        this.errorMessage = '';
        this.cd.detectChanges();
      },
      error: () => {
        this.errorMessage = 'Impossible de modifier cet avis. Veuillez réessayer.';
      },
    });
  }

  askDelete(avis: AvisItem): void {
    this.pendingDeleteId = avis.id;
    this.confirmTitle = 'Supprimer cet avis ?';
    this.confirmMessage = `L'avis de ${avis.authorName} sera définitivement supprimé.`;
    this.confirmLabel = 'Supprimer';
    this.confirmDanger = true;
    this.confirmVisible = true;
  }

  cancelConfirm(): void {
    this.confirmVisible = false;
    this.pendingDeleteId = null;
  }

  confirmDelete(): void {
    const id = this.pendingDeleteId;
    if (id === null) return;

    this.avisService.supprimerAvis(id).subscribe({
      next: () => {
        this.avisItems = this.avisItems.filter(item => item.id !== id);
        this.groupedAvis = groupAvisParEvenement(this.avisItems);
        this.confirmVisible = false;
        this.pendingDeleteId = null;
        this.successMessage = 'Avis supprimé avec succès.';
        this.errorMessage = '';
        this.cd.detectChanges();
      },
      error: () => {
        this.errorMessage = 'Impossible de supprimer cet avis. Veuillez réessayer.';
      },
    });
  }
}