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
  allAvisItems: AvisItem[] = [];
  mineAvisItems: AvisItem[] = [];

  activeTab: 'all' | 'mine' = 'all';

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

    this.loadData(this.currentPrefillEventId);
  }

  private loadData(prefillEventId: number | null): void {
    this.loading = true;
    this.canRetry = false;
    this.errorMessage = '';
    this.successMessage = '';

    forkJoin({
      all: this.avisService.getTousAvis(),
      mine: this.avisService.getMesAvis(),
      evenements: this.evenementService.listeEvenements(),
    }).subscribe({
      next: ({ all, mine, evenements }) => {
        this.evenements = [...evenements].sort(
          (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime()
        );
        this.allAvisItems = all.map(toAvisItem);
        this.mineAvisItems = mine.map(toAvisItem);
        this.applyTab(this.activeTab, true);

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
      error: (error) => {
        this.loading = false;
        this.canRetry = true;
        this.errorMessage = this.errorMessageFrom(
          error,
          'Impossible de charger vos avis et les événements. Vérifiez votre connexion.'
        );
        this.cd.detectChanges();
      },
    });
  }

  retryLoad(): void {
    if (!this.currentMembreId) return;
    this.loadData(this.currentPrefillEventId);
  }

  private applyTab(tab: 'all' | 'mine', expandFirst = false): void {
    this.activeTab = tab;
    this.avisItems = tab === 'all' ? this.allAvisItems : this.mineAvisItems;
    this.groupedAvis = groupAvisParEvenement(this.avisItems);

    if (expandFirst || this.expandedEventIds.size === 0) {
      this.expandedEventIds.clear();
      if (this.groupedAvis.length > 0) {
        this.expandedEventIds.add(this.groupedAvis[0].eventId);
      }
    }
  }

  setActiveTab(tab: 'all' | 'mine'): void {
    if (this.activeTab === tab) return;
    this.expandedEventIds.clear();
    this.applyTab(tab);
    this.cd.detectChanges();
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

  private errorMessageFrom(error: unknown, fallback: string): string {
    const anyError = error as { error?: any; message?: string } | null;
    const body = anyError?.error;
    const message =
      typeof body === 'string'
        ? body
        : body?.message ??
          (typeof body?.error === 'string' ? body.error : body?.error?.message) ??
          anyError?.message;
    return message || fallback;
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
        this.reloadReviews();
      },
      error: err => {
        this.submitting = false;
        this.errorMessage = this.errorMessageFrom(
          err,
          'Impossible de publier votre avis. Veuillez réessayer.'
        );
      },
    });
  }

  private reloadReviews(): void {
    forkJoin({
      all: this.avisService.getTousAvis(),
      mine: this.avisService.getMesAvis(),
    }).subscribe({
      next: ({ all, mine }) => {
        this.allAvisItems = all.map(toAvisItem);
        this.mineAvisItems = mine.map(toAvisItem);
        this.applyTab(this.activeTab, false);
        this.cd.detectChanges();
      },
      error: (error) => {
        this.errorMessage = this.errorMessageFrom(
          error,
          'Avis publié, mais impossible de recharger la liste.'
        );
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
        this.editingId = null;
        this.editingContenu = '';
        this.successMessage = 'Avis modifié avec succès.';
        this.errorMessage = '';
        this.reloadReviews();
      },
      error: (error) => {
        this.errorMessage = this.errorMessageFrom(
          error,
          'Impossible de modifier cet avis. Veuillez réessayer.'
        );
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
        this.confirmVisible = false;
        this.pendingDeleteId = null;
        this.successMessage = 'Avis supprimé avec succès.';
        this.errorMessage = '';
        this.reloadReviews();
      },
      error: (error) => {
        this.errorMessage = this.errorMessageFrom(
          error,
          'Impossible de supprimer cet avis. Veuillez réessayer.'
        );
      },
    });
  }
}