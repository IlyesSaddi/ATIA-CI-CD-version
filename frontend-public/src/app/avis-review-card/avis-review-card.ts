import { DatePipe } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { AvisItem } from '../model/avis.model';
import { AvisStarRating } from '../avis-star-rating/avis-star-rating';

@Component({
  selector: 'app-avis-review-card',
  standalone: true,
  imports: [AvisStarRating, DatePipe],
  templateUrl: './avis-review-card.html',
  styleUrl: './avis-review-card.css',
})
export class AvisReviewCard {
  @Input({ required: true }) avis!: AvisItem;
  @Input() showStatus = false;
  @Input() editing = false;
  @Input() editValue = '';

  @Output() editValueChange = new EventEmitter<string>();

  onEditInput(event: Event): void {
    this.editValueChange.emit((event.target as HTMLTextAreaElement).value);
  }
}