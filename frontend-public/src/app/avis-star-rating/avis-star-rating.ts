import { Component, EventEmitter, Input, Output } from '@angular/core';

@Component({
  selector: 'app-avis-star-rating',
  standalone: true,
  templateUrl: './avis-star-rating.html',
  styleUrl: './avis-star-rating.css',
})
export class AvisStarRating {
  @Input() value = 0;
  @Input() readOnly = false;

  @Output() ratingChange = new EventEmitter<number>();

  readonly stars = [1, 2, 3, 4, 5];

  select(rating: number): void {
    if (this.readOnly) return;
    this.ratingChange.emit(rating);
  }
}