(() => {
  const list = document.getElementById('notifications');
  const notice = document.getElementById('notice');
  const summary = document.getElementById('summary');
  const markAllButton = document.getElementById('mark-all');
  const apiUrl = (action, params = {}) => {
    const url = new URL(`../api/notifications.php?action=${action}`, document.baseURI);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
    return url;
  };
  const token = () => localStorage.getItem('myToken') || '';
  let notifications = [];
  let busy = false;

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[char]);

  async function request(action, options = {}) {
    const response = await fetch(apiUrl(action, options.params), {
      method: options.method || 'GET',
      headers: { Authorization: `Bearer ${token()}`, 'Content-Type': 'application/json' },
      body: options.method && options.method !== 'GET' ? '{}' : undefined,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
      if (response.status === 401 || response.status === 403) {
        throw new Error('Votre session administrateur est absente ou expirée. Connectez-vous puis réessayez.');
      }
      throw new Error(result.message || 'La requête de notifications a échoué.');
    }
    return result;
  }

  function render() {
    const unreadCount = notifications.filter((item) => !(item.lu ?? item.lue)).length;
    summary.textContent = `${notifications.length} notification${notifications.length === 1 ? '' : 's'} · ${unreadCount} non lue${unreadCount === 1 ? '' : 's'}`;
    markAllButton.disabled = busy || unreadCount === 0;
    list.innerHTML = notifications.map((item) => {
      const read = Boolean(item.lu ?? item.lue);
      const title = item.titre || item.title || 'Notification';
      const date = item.dateCreation || item.date_creation;
      const dateLabel = date ? new Date(date).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }) : '';
      const member = [item.prenom, item.nom].filter(Boolean).join(' ');
      return `<li class="notification ${read ? 'read' : 'unread'}" data-id="${escapeHtml(item.id)}">
        <span class="dot" aria-hidden="true"></span>
        <div class="content">
          <div class="title-row"><h2>${escapeHtml(title)}</h2><time class="date">${escapeHtml(dateLabel)}</time></div>
          <p class="message">${escapeHtml(item.message || '')}</p>
          ${member ? `<p class="meta">Membre : ${escapeHtml(member)}</p>` : ''}
          ${read ? '<span class="meta">Lue</span>' : '<button class="read-button" type="button" data-action="read">Marquer comme lue</button>'}
        </div>
      </li>`;
    }).join('');
  }

  async function load() {
    notice.textContent = 'Chargement des notifications…';
    notice.className = 'notice';
    list.replaceChildren();
    try {
      notifications = await request('all-admin');
      if (!Array.isArray(notifications)) throw new Error('Réponse inattendue du serveur.');
      notice.hidden = notifications.length > 0;
      if (!notifications.length) notice.textContent = 'Aucune notification pour le moment.';
      render();
    } catch (error) {
      notice.hidden = false;
      notice.className = 'notice error';
      notice.textContent = error.message;
      summary.textContent = 'Chargement impossible';
    }
  }

  list.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-action="read"]');
    if (!button || busy) return;
    const row = button.closest('[data-id]');
    const item = notifications.find((entry) => String(entry.id) === row?.dataset.id);
    if (!item || (item.lu ?? item.lue)) return;
    busy = true;
    render();
    try {
      await request('lire', { method: 'PUT', params: { id: item.id } });
      item.lu = true;
    } catch (error) {
      notice.hidden = false;
      notice.className = 'notice error';
      notice.textContent = error.message;
    } finally {
      busy = false;
      render();
    }
  });

  markAllButton.addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    markAllButton.disabled = true;
    try {
      await request('tout-lire', { method: 'PUT' });
      notifications.forEach((item) => { item.lu = true; });
      notice.hidden = false;
      notice.className = 'notice';
      notice.textContent = 'Toutes les notifications ont été marquées comme lues.';
    } catch (error) {
      notice.hidden = false;
      notice.className = 'notice error';
      notice.textContent = error.message;
    } finally {
      busy = false;
      render();
    }
  });

  load();
})();
