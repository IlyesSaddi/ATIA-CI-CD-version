(() => {
  const apiUrl = (action) => new URL(`../api/notifications.php?action=${action}`, document.baseURI);
  const token = () => localStorage.getItem('myToken') || '';

  async function markAllRead() {
    const response = await fetch(apiUrl('tout-lire'), {
      method: 'PUT',
      headers: { Authorization: `Bearer ${token()}`, 'Content-Type': 'application/json' },
      body: '{}',
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || 'Impossible de marquer les notifications comme lues.');
    window.location.reload();
  }

  document.addEventListener('click', (event) => {
    const control = event.target instanceof Element ? event.target.closest('button, a') : null;
    if (!control) return;

    const label = (control.textContent || '').replace(/\s+/g, ' ').trim();
    if (control.matches('a') && label === 'Voir toutes les notifications') {
      event.preventDefault();
      event.stopImmediatePropagation();
      window.location.assign(new URL('notifications.html', document.baseURI));
      return;
    }

    if (control.matches('button') && label === 'Tout lire') {
      event.preventDefault();
      event.stopImmediatePropagation();
      control.disabled = true;
      markAllRead().catch((error) => {
        control.disabled = false;
        window.alert(error.message);
      });
    }
  }, true);
})();
