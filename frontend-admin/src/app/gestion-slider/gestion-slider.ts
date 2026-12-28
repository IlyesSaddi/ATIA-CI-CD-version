import { ChangeDetectorRef, Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { NavigationEnd, Router } from '@angular/router';
import { Menu } from '../menu/menu';
import { Header } from '../header/header';
import { environment } from '../../environments/environment';

interface Slide {
  id: number;
  imagePath: string;
  title: string;
  subtitle: string;
  buttonText: string;
  buttonLink: string;
  buttonMode: 'NONE'|'SINGLE'|'DUAL';
  button2Text: string;
  button2Link: string;
  position: number;
  isActive: boolean;
  imageUrl: string;
  image_url?: string;
}

@Component({
  selector: 'app-gestion-slider',
  standalone: true,
  imports: [CommonModule, FormsModule, Menu, Header],
  templateUrl: './gestion-slider.html',
  styleUrl: './gestion-slider.css',
})
export class GestionSlider implements OnInit {
  slides: Slide[] = [];
  isLoading = true;
  isAddModalOpen = false;
  isEditMode = false;
  editingId: number | null = null;
  error = '';
  success = '';
  newSlide = { title: '', subtitle: '', buttonText: '', buttonLink: '', buttonMode: 'SINGLE', button2Text: '', button2Link: '', button1Link: '', position: 0, isActive: true, image: '' };
  previewUrl = '';
  selectedFile: File | null = null;
  get fileName(): string { return this.newSlide.image || 'Image actuelle'; }

  constructor(private http: HttpClient, private cdr: ChangeDetectorRef, private router: Router) {}

  private token() { return localStorage.getItem('myToken') || ''; }
  private auth() { return { headers: { Authorization: 'Bearer ' + this.token() } }; }

  ngOnInit() {
    this.router.events.subscribe(event => {
      if (event instanceof NavigationEnd) this.loadSliders();
    });
    this.loadSliders();
  }

  loadSliders() {
    this.isLoading = true;
    this.cdr.detectChanges();
    this.http.get<Slide[]>(`${environment.apiBaseUrl}/api/slider/admin`, this.auth())
      .subscribe({
        next: s => {
          this.slides = s.sort((a, b) => a.position - b.position);
          this.error = '';
          this.isLoading = false;
          this.cdr.detectChanges();
        },
        error: e => {
          this.error = 'Impossible de charger les slides (' + e.status + ')';
          this.isLoading = false;
          this.cdr.detectChanges();
        }
      });
  }

  openAddModal() {
    this.isEditMode = false;
    this.editingId = null;
    this.newSlide = { title: '', subtitle: '', buttonText: '', buttonLink: '', buttonMode: 'SINGLE', button2Text: '', button2Link: '', button1Link: '', position: this.slides.length, isActive: true, image: '' }; this.selectedFile = null;
    this.previewUrl = '';
    this.error = '';
    this.success = '';
    this.isAddModalOpen = true;
  }

  openEditModal(s: Slide) {
    this.isEditMode = true;
    this.editingId = s.id;
    this.newSlide = { title: s.title, subtitle: s.subtitle, buttonText: s.buttonText, buttonLink: s.buttonLink, buttonMode: s.buttonMode || 'SINGLE', button2Text: s.button2Text || '', button2Link: s.button2Link || '', button1Link: s.buttonLink || '', position: s.position, isActive: s.isActive, image: '' }; this.selectedFile = null;
    this.previewUrl = s.imageUrl;
    this.error = '';
    this.success = '';
    this.isAddModalOpen = true;
  }

  closeModal() { this.isAddModalOpen = false; this.previewUrl = ''; }

  onFile(e: any) {
    const f = e.target.files?.[0];
    if (f) {
      this.selectedFile = f;
      this.newSlide.image = f.name;
      this.previewUrl = URL.createObjectURL(f);
    }
  }

  save() {
    if (this.newSlide.buttonMode === 'DUAL') {
      this.newSlide.buttonText = "Rejoindre l'ATIA →";
      this.newSlide.buttonLink = this.newSlide.button1Link;
      this.newSlide.button2Text = 'En savoir plus';
      this.newSlide.button2Link = this.newSlide.button2Link;
    } else if (this.newSlide.buttonMode === 'NONE') {
      this.newSlide.buttonText = '';
      this.newSlide.buttonLink = '';
      this.newSlide.button2Text = '';
      this.newSlide.button2Link = '';
    }
    const fd = new FormData();
    fd.append('title', this.newSlide.title);
    fd.append('subtitle', this.newSlide.subtitle);
    fd.append('button_text', this.newSlide.buttonText);
    fd.append('button_link', this.newSlide.buttonLink);
    fd.append('button_mode', this.newSlide.buttonMode);
    fd.append('button2_text', this.newSlide.button2Text);
    fd.append('button2_link', this.newSlide.button2Link);
    fd.append('position', String(this.newSlide.position));
    fd.append('is_active', this.newSlide.isActive ? '1' : '0');
    if (this.selectedFile) fd.append('image', this.selectedFile);

    const req = this.isEditMode
      ? this.http.post(`${environment.apiBaseUrl}/api/slider/update/${this.editingId}`, fd, this.auth())
      : this.http.post(`${environment.apiBaseUrl}/api/slider/create`, fd, this.auth());

    req.subscribe({
      next: () => { this.success = 'Slide enregistré'; this.closeModal(); this.loadSliders(); },
      error: e => this.error = 'Enregistrement impossible (' + e.status + ')'
    });
  }

  toggleActive(s: Slide) {
    const fd = new FormData();
    fd.append('id', String(s.id));
    fd.append('is_active', s.isActive ? '0' : '1');
    this.http.post(`${environment.apiBaseUrl}/api/slider/update/${s.id}`, fd, this.auth())
      .subscribe({
        next: () => { s.isActive = !s.isActive; this.success = 'Statut mis à jour'; },
        error: e => this.error = 'Impossible de modifier le statut (' + e.status + ')'
      });
  }

  remove(id: number) {
    if (!confirm('Supprimer ce slide ?')) return;
    this.http.delete(`${environment.apiBaseUrl}/api/slider/delete/${id}`, this.auth())
      .subscribe({ next: () => { this.success = 'Slide supprimé'; this.loadSliders(); }, error: e => this.error = 'Suppression impossible (' + e.status + ')' });
  }
}