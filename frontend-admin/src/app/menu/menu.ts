import { Component, OnDestroy, OnInit } from '@angular/core';
import { RouterLink, RouterLinkActive } from '@angular/router';
import { MobileMenuService } from '../services/mobile-menu.service';
import { Subscription } from 'rxjs';
import { CommonModule } from '@angular/common';

@Component({
  selector: 'app-menu',
  standalone: true,
  imports: [CommonModule,RouterLink, RouterLinkActive],
  templateUrl: './menu.html',
  styleUrl: './menu.css',
})
export class Menu implements OnInit, OnDestroy {
  isMobileMenuOpen = false;
  private sub?: Subscription;

  constructor(private mobileMenu: MobileMenuService) {}

  ngOnInit(): void {
    this.sub = this.mobileMenu.isOpen.subscribe(open => (this.isMobileMenuOpen = open));
  }

  ngOnDestroy(): void {
    this.sub?.unsubscribe();
  }

  closeMenu(): void {
    this.mobileMenu.close();
  }

  closeMobileMenu(): void {
    this.mobileMenu.close();
  }
}
