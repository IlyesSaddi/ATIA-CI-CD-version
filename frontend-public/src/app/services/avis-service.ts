import { HttpClient, HttpErrorResponse, HttpHeaders } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable, catchError, throwError } from 'rxjs';
import { environment } from '../../environments/environment';
import { Avis } from '../model/avis.model';

@Injectable({
  providedIn: 'root',
})
export class AvisService {

  private base = `${environment.apiBaseUrl}/api/avis.php`;

  constructor(private http: HttpClient) {}

  private getAuthHeaders(): HttpHeaders {
    const token = localStorage.getItem('membreToken');
    return new HttpHeaders({
      'Authorization': `Bearer ${token}`
    });
  }

  private getJsonHeaders(): HttpHeaders {
    const token = localStorage.getItem('membreToken');
    return new HttpHeaders({
      'Content-Type': 'application/json',
      'Authorization': `Bearer ${token}`
    });
  }

  private handleRequest<T>(request: Observable<T>, context: string): Observable<T> {
    return request.pipe(catchError((error: HttpErrorResponse) => {
      const body = error?.error;
      const message = typeof body === 'string'
        ? body
        : body?.message ?? body?.error ?? error?.message;
      console.error(`[ATIA avis] ${context} failed (${error?.status})`, message ?? error);
      return throwError(() => error);
    }));
  }

  ajouterAvis(contenu: string, membreId: number, evenementId: number, note: number): Observable<Avis> {
    return this.http.post<Avis>(
      `${this.base}?action=ajouter`,
      { contenu, membreId, evenementId, note },
      { headers: this.getJsonHeaders() }
    );
  }

  modifierAvis(id: number, contenu: string): Observable<Avis> {
    return this.http.put<Avis>(
      `${this.base}?action=modifier&id=${id}`,
      { contenu },
      { headers: this.getJsonHeaders() }
    );
  }

  getTousAvis(): Observable<Avis[]> {
    return this.handleRequest(
      this.http.get<Avis[]>(
        `${this.base}?action=published`,
        { headers: this.getAuthHeaders() }
      ),
      'getTousAvis'
    );
  }

  getMesAvis(): Observable<Avis[]> {
    return this.handleRequest(
      this.http.get<Avis[]>(
        `${this.base}?action=published&mine=1`,
        { headers: this.getAuthHeaders() }
      ),
      'getMesAvis'
    );
  }

  getAvisByEvenement(evenementId: number): Observable<Avis[]> {
    return this.handleRequest(
      this.http.get<Avis[]>(
        `${this.base}?action=by-evenement&id=${evenementId}`,
        { headers: this.getAuthHeaders() }
      ),
      'getAvisByEvenement'
    );
  }

  supprimerAvis(id: number): Observable<void> {
    return this.handleRequest(
      this.http.delete<void>(
        `${this.base}?action=supprimer&id=${id}`,
        { headers: this.getAuthHeaders() }
      ),
      'supprimerAvis'
    );
  }

  getTopAvis(): Observable<any[]> {
    return this.http.get<any[]>(`${this.base}?action=top`);
  }
}