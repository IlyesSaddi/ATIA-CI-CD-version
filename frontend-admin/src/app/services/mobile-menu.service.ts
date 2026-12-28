import { Injectable } from '@angular/core';
import { BehaviorSubject } from 'rxjs';

@Injectable({ providedIn: 'root' })
export class MobileMenuService {
  readonly isOpen = new BehaviorSubject<boolean>(false);

  toggle(): void {
    this.isOpen.next(!this.isOpen.value);
  }

  open(): void {
    this.isOpen.next(true);
  }

  close(): void {
    this.isOpen.next(false);
  }
}
