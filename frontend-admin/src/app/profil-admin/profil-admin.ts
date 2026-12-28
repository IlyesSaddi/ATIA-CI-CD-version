import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Menu } from '../menu/menu';
import { Header } from '../header/header';

@Component({
  selector: 'app-profil-admin',
  standalone: true,
  imports: [CommonModule, Menu, Header],
  templateUrl: './profil-admin.html',
  styleUrl: './profil-admin.css',
})
export class ProfilAdmin {}
