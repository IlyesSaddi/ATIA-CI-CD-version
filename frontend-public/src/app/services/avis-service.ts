import { HttpClient, HttpHeaders, HttpParams } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Avis } from '../model/avis.model';

@Injectable({
  providedIn: 'root',
})
export class AvisService {

  private base = `${environment.apiBaseUrl}/api/avis`;

  constructor(private http: HttpClient) {}

  private getHeaders(): HttpHeaders {
    const token = localStorage.getItem('membreToken');
    return new HttpHeaders({
      'Content-Type': 'application/json',
      'Authorization': `Bearer ${token}`
    });
  }

  getAvis(evenementId?: number, membreId?: number): Observable<Avis[]> {
    let params = new HttpParams();
    if (evenementId) params = params.set('evenement_id', String(evenementId));
    if (membreId) params = params.set('membre_id', String(membreId));
    return this.http.get<Avis[]>(this.base, { params });
  }

  getAvisByEvenement(evenementId: number): Observable<Avis[]> {
    return this.getAvis(evenementId);
  }

  getAvisByMembre(membreId: number): Observable<Avis[]> {
    return this.getAvis(undefined, membreId);
  }

  ajouterAvis(evenementId: number, note: number, commentaire: string): Observable<Avis> {
    return this.http.post<Avis>(
      this.base,
      { evenement_id: evenementId, note, commentaire },
      { headers: this.getHeaders() }
    );
  }

  modifierAvis(id: number, note: number, commentaire: string): Observable<Avis> {
    return this.http.put<Avis>(
      `${this.base}?id=${id}`,
      { note, commentaire },
      { headers: this.getHeaders() }
    );
  }

  supprimerAvis(id: number): Observable<void> {
    return this.http.delete<void>(`${this.base}?id=${id}`, { headers: this.getHeaders() });
  }
}