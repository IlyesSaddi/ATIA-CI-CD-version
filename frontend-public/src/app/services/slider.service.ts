import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { environment } from '../../environments/environment';

@Injectable({ providedIn: 'root' })
export class SliderService {
  private base = `${environment.apiBaseUrl}/api/slider`;
  constructor(private http: HttpClient) {}
  list() { return this.http.get<any[]>(this.base); }
}
