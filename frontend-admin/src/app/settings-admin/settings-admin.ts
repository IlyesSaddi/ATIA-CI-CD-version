import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Menu } from '../menu/menu';
import { Header } from '../header/header';

@Component({
  selector: 'app-settings-admin',
  standalone: true,
  imports: [CommonModule, FormsModule, Menu, Header],
  templateUrl: './settings-admin.html',
  styleUrl: './settings-admin.css',
})
export class SettingsAdmin {
  settings = {
    notifications: true,
    security: true,
    animations: true,
    compact: false,
  };
  savedMessage = '';

  saveSettings(): void {
    this.savedMessage = 'Paramètres enregistrés avec succès';
  }
}
