import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';

function loadScript(src: string): Promise<void> {
  return new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = src;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error(`Failed to load ${src}`));
    document.body.appendChild(script);
  });
}

bootstrapApplication(App, appConfig)
  .then(async () => {
    await new Promise((resolve) => requestAnimationFrame(() => resolve(null)));
    await loadScript('assets/avis-membre.js');
    await loadScript('assets/navbar-scroll.js');
  })
  .catch((err) => console.error(err));
