(function () {
  'use strict';

  if (window.__avisMembreMemberSpace) return;
  window.__avisMembreMemberSpace = true;

  var AVIS_API = new URL('api/avis.php', document.baseURI).href;
  var EVENTS_API = new URL('api/evenements.php', document.baseURI).href;
  var STYLE_ID = 'avis-membre-member-space-styles';
  var CARD_SELECTOR = '[data-mav-mes-card]';
  var state = { loaded: false, timer: null };

  function getToken() {
    return localStorage.getItem('membreToken');
  }

  function getTokenId() {
    var token = getToken();
    if (!token) return null;
    try {
      var part = token.split('.')[1];
      var base64 = part.replace(/-/g, '+').replace(/_/g, '/');
      base64 += '='.repeat((4 - (base64.length % 4)) % 4);
      var binary = atob(base64);
      var bytes = Uint8Array.from(binary, function (c) { return c.charCodeAt(0); });
      var payload = JSON.parse(new TextDecoder().decode(bytes));
      var id = payload.id !== undefined ? payload.id : (payload.membreId !== undefined ? payload.membreId : payload.sub);
      return id ? Number(id) : null;
    } catch (error) {
      return null;
    }
  }

  function myId() {
    return getTokenId();
  }

  function authHeaders(extra) {
    var headers = Object.assign({ Accept: 'application/json' }, extra || {});
    var token = getToken();
    if (token) headers.Authorization = 'Bearer ' + token;
    return headers;
  }

  function request(url, options) {
    var opts = Object.assign({ headers: { Accept: 'application/json' } }, options || {});
    opts.headers = authHeaders(opts.headers);
    return fetch(url, opts).then(function (response) {
      return response.text().then(function (text) {
        var data = null;
        if (text) {
          try { data = JSON.parse(text); } catch (error) { data = null; }
        }
        if (!response.ok) {
          var message = data && (data.message || data.error) ? String(data.message || data.error) : 'La requête a échoué (' + response.status + ').';
          var error = new Error(message);
          error.status = response.status;
          throw error;
        }
        if (data && typeof data === 'object' && !Array.isArray(data) && data.error) {
          throw new Error(String(data.error));
        }
        return data;
      });
    });
  }

  function normalizeAvis(raw) {
    if (!raw || typeof raw !== 'object') return null;
    var membre = raw.membre && typeof raw.membre === 'object'
      ? raw.membre
      : { id: raw.membre_id !== undefined ? raw.membre_id : raw.membreId, nom: raw.nom || null, prenom: raw.prenom || null };
    var evenement = raw.evenement && typeof raw.evenement === 'object'
      ? raw.evenement
      : { id: raw.evenement_id !== undefined ? raw.evenement_id : raw.evenementId, titre: raw.evenement_titre || raw.evenementTitle || null };
    var note = Number(raw.note !== undefined ? raw.note : (raw.rating !== undefined ? raw.rating : 0));
    return {
      id: Number(raw.id),
      contenu: String(raw.contenu !== undefined ? raw.contenu : (raw.commentaire !== undefined ? raw.commentaire : '')).trim(),
      date: raw.date_avis !== undefined ? raw.date_avis : (raw.dateAvis !== undefined ? raw.dateAvis : (raw.date || raw.created_at || '')),
      note: Number.isFinite(note) ? Math.max(0, Math.min(5, Math.round(note))) : 0,
      membre: membre,
      evenement: evenement
    };
  }

  function memberName(membre) {
    if (!membre) return 'Membre';
    var name = [membre.prenom, membre.nom].filter(Boolean).join(' ').trim();
    return name || membre.email || 'Membre';
  }

  function initials(membre) {
    var parts = [membre && membre.prenom, membre && membre.nom].filter(Boolean);
    if (!parts.length) return '?';
    return parts.map(function (part) { return part.charAt(0).toUpperCase(); }).join('').slice(0, 2);
  }

  function starsHtml(note) {
    var value = Math.max(0, Math.min(5, Math.round(Number(note) || 0)));
    var label = value > 0 ? value + ' sur 5 étoiles' : 'Non noté';
    return '<span class="mav-stars" aria-label="' + esc(label) + '">' + ('★'.repeat(value)) + ('☆'.repeat(5 - value)) + '</span>';
  }

  function formatDate(value) {
    if (!value) return '';
    var date = new Date(value);
    if (Number.isNaN(date.getTime())) return String(value);
    return date.toLocaleDateString('fr-TN', { day: '2-digit', month: 'long', year: 'numeric' });
  }

  function esc(value) {
    return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (char) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char];
    });
  }

  function ensureStyles() {
    if (document.getElementById(STYLE_ID)) return;
    var style = document.createElement('style');
    style.id = STYLE_ID;
    style.textContent = [
      '.mav-mes-card{background:#fff!important;border:1px solid #dbe3ec!important;border-radius:16px!important;box-shadow:0 10px 30px rgba(15,45,95,.08)!important;color:#0f172a;font-family:inherit;padding:22px;margin:0 0 24px}',
      '.mav-mes-card h2{margin:0 0 16px;font-size:1.3rem;line-height:1.3;color:#0f172a}',
      '.mav-mes-form{display:flex;flex-direction:column;gap:12px}',
      '.mav-field{display:flex;flex-direction:column;gap:6px;max-width:760px}',
      '.mav-field label{font-size:.85rem;font-weight:700;color:#334155}',
      '.mav-select{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;color:#0f172a;background:#fff}',
      '.mav-textarea{width:100%;resize:vertical;min-height:120px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:12px;font:inherit;color:#0f172a;background:#fff}',
      '.mav-textarea:focus,.mav-select:focus{outline:2px solid #93c5fd;outline-offset:1px;border-color:#2563eb}',
      '.mav-stars{display:flex;gap:2px;align-items:center}',
      '.mav-star{background:none;border:0;padding:2px;font-size:34px;line-height:1;cursor:pointer;color:#cbd5e1;transition:color .15s,transform .15s}',
      '.mav-star:hover,.mav-star.is-active{color:#f59e0b}',
      '.mav-star:hover{transform:scale(1.08)}',
      '.mav-star:focus-visible{outline:2px solid #2563eb;outline-offset:2px;border-radius:4px}',
      '.mav-form-footer{display:flex;align-items:center;gap:12px;flex-wrap:wrap}',
      '.mav-status{flex:1 1 220px;font-size:.9rem;color:#475569;min-height:1.2em}',
      '.mav-status.is-error{color:#b91c1c}.mav-status.is-success{color:#15803d}',
      '.mav-publish{background:#1a2e4a;color:#fff;border:0;border-radius:10px;padding:12px 22px;font:inherit;font-weight:700;cursor:pointer;transition:background .15s}',
      '.mav-publish:hover{background:#12203a}.mav-publish:disabled{opacity:.7;cursor:wait}',
      '.mav-publish:focus-visible{outline:2px solid #93c5fd;outline-offset:2px}',
      '.mav-published{margin-top:24px}',
      '.mav-published h3{margin:0 0 12px;font-size:1.15rem;color:#0f172a}',
      '.mav-list{display:flex;flex-direction:column;gap:12px}',
      '.mav-item{border:1px solid #e5eaf1;border-radius:14px;padding:14px 16px;background:#fcfdff}',
      '.mav-item-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}',
      '.mav-author{display:flex;align-items:center;gap:10px;min-width:0}',
      '.mav-avatar{width:38px;height:38px;flex:0 0 38px;border-radius:50%;background:#e8f0fe;color:#1a2e4a;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.9rem}',
      '.mav-name{font-weight:700;color:#0f172a;line-height:1.3}',
      '.mav-meta{font-size:.78rem;color:#64748b;margin-top:2px}',
      '.mav-stars{color:#f59e0b;letter-spacing:1px;white-space:nowrap;font-size:1rem}',
      '.mav-content{margin:10px 0 0;font-size:.9rem;line-height:1.6;color:#334155;white-space:pre-wrap;overflow-wrap:anywhere}',
      '.mav-item-actions{margin-top:10px;display:flex;justify-content:flex-end}',
      '.mav-delete{background:#fff;color:#b91c1c;border:1px solid #fecaca;border-radius:8px;padding:6px 10px;font:inherit;font-size:.8rem;font-weight:700;cursor:pointer}',
      '.mav-delete:hover{background:#fef2f2}',
      '.mav-badge{display:inline-block;background:#e8f0fe;color:#1a2e4a;border-radius:999px;padding:3px 10px;font-size:.72rem;font-weight:700;white-space:nowrap}',
      '.mav-empty-list{margin:0;color:#64748b;font-size:.9rem}',
      '@media (max-width:768px){.mav-mes-card{padding:16px}.mav-item-top{flex-direction:column}.mav-publish,.mav-new{width:100%}.mav-star{font-size:29px}}'
    ].join('');
    document.head.appendChild(style);
  }

  function buildMesCard() {
    var card = document.createElement('section');
    card.className = 'mav-mes-card';
    card.id = 'atia-mes-avis-box';
    card.setAttribute('data-mav-mes-card', 'true');
    card.innerHTML =
      '<h2>✍️ Écrire un avis sur un événement</h2>' +
      '<form class="mav-mes-form" novalidate>' +
        '<div class="mav-field"><label for="mav-mes-event">Événement</label><select class="mav-select" id="mav-mes-event" data-mav-event-select></select></div>' +
        '<div class="mav-stars" data-mav-star-group role="group" aria-label="Note sur 5 étoiles" data-selected="0">' +
          [1, 2, 3, 4, 5].map(function (n) {
            return '<button type="button" class="mav-star" data-star="' + n + '" aria-label="' + n + ' étoile' + (n > 1 ? 's' : '') + '">★</button>';
          }).join('') +
        '</div>' +
        '<textarea class="mav-textarea" rows="4" placeholder="Écrivez votre avis ici..." data-mav-textarea></textarea>' +
        '<div class="mav-form-footer"><span class="mav-status" role="status"></span><button type="submit" class="mav-publish">Publier mon avis</button></div>' +
      '</form>' +
      '<div class="mav-published">' +
        '<h3>Les avis publiés</h3>' +
        '<div class="mav-list"></div>' +
      '</div>';
    return card;
  }

  function setStars(group, value) {
    if (!group) return;
    group.dataset.selected = String(value);
    Array.prototype.forEach.call(group.querySelectorAll('.mav-star'), function (button) {
      button.classList.toggle('is-active', Number(button.dataset.star) <= value);
      button.setAttribute('aria-pressed', Number(button.dataset.star) <= value ? 'true' : 'false');
    });
  }

  function avisItemHtml(avis, canDelete) {
    var mine = !!(avis.membre && Number(avis.membre.id) === myId());
    var badge = mine ? '<span class="mav-badge">Mes avis</span>' : '';
    var action = canDelete && mine ? '<div class="mav-item-actions"><button type="button" class="mav-delete" data-delete-id="' + esc(avis.id) + '">Supprimer</button></div>' : '';
    return '<article class="mav-item" data-av-id="' + esc(avis.id) + '">' +
      '<div class="mav-item-top">' +
        '<div class="mav-author"><span class="mav-avatar">' + esc(initials(avis.membre)) + '</span><div><div class="mav-name">' + esc(memberName(avis.membre)) + '</div><div class="mav-meta">' + esc(formatDate(avis.date)) + '</div></div></div>' +
        badge + starsHtml(avis.note) +
      '</div>' +
      '<p class="mav-content">' + esc(avis.contenu) + '</p>' +
      action +
    '</article>';
  }

  function renderAvisList(container, avis) {
    if (!container) return;
    if (!avis.length) {
      container.innerHTML = '<p class="mav-empty-list">Aucun avis publié pour le moment.</p>';
      return;
    }
    container.innerHTML = avis.map(function (avis) { return avisItemHtml(avis, true); }).join('');
  }

  function loadEvents(select) {
    if (!select) return Promise.resolve();
    return request(EVENTS_API + '?action=all').then(function (data) {
      var rows = Array.isArray(data) ? data : (data && (data.evenements || data.events || data.data)) || [];
      var options = rows.map(function (event) {
        var id = event.id !== undefined ? event.id : (event.evenement && event.evenement.id);
        var titre = event.titre || (event.evenement && event.evenement.titre) || ('Événement ' + id);
        var date = event.date || (event.evenement && event.evenement.date) || '';
        return '<option value="' + esc(id) + '">' + esc(titre) + (date ? ' — ' + esc(formatDate(date)) : '') + '</option>';
      }).join('');
      select.innerHTML = options || '<option value="">Aucun événement disponible</option>';
      select.disabled = !options;
    }).catch(function (error) {
      if (select) select.innerHTML = '<option value="">Impossible de charger les événements</option>';
      var card = select && select.closest('[data-mav-mes-card]');
      var status = card ? card.querySelector('.mav-status') : null;
      if (status) { status.textContent = error.message; status.classList.add('is-error'); }
    });
  }

  function loadAvis(card) {
    var list = card ? card.querySelector('.mav-list') : null;
    if (!list) return Promise.resolve();
    return request(AVIS_API).then(function (data) {
      var rows = Array.isArray(data) ? data : (data && (data.avis || data.data)) || [];
      renderAvisList(list, rows.map(normalizeAvis).filter(Boolean));
      card.dataset.loaded = 'true';
    }).catch(function (error) {
      list.innerHTML = '<p class="mav-empty-list">Impossible de charger les avis : ' + esc(error.message) + '</p>';
    });
  }

  function bindCard(card) {
    if (card.dataset.mavBound === 'true') return;
    card.dataset.mavBound = 'true';
    var group = card.querySelector('[data-mav-star-group]');
    var form = card.querySelector('form');
    var textarea = card.querySelector('[data-mav-textarea]');
    var status = card.querySelector('.mav-status');
    var publish = card.querySelector('.mav-publish');
    var select = card.querySelector('[data-mav-event-select]');
    var list = card.querySelector('.mav-list');

    if (group) {
      group.addEventListener('click', function (event) {
        var button = event.target.closest('.mav-star');
        if (!button) return;
        setStars(group, Number(button.dataset.star));
      });
    }
    if (select) loadEvents(select);

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      var note = Number(group && group.dataset.selected ? group.dataset.selected : 0);
      var commentaire = textarea ? textarea.value.trim() : '';
      var evenementId = select && select.value ? Number(select.value) : 0;
      status.classList.remove('is-error', 'is-success');
      if (!getToken()) {
        status.textContent = 'Veuillez vous connecter pour publier un avis.';
        status.classList.add('is-error');
        return;
      }
      if (!evenementId) {
        status.textContent = 'Veuillez choisir un événement.';
        status.classList.add('is-error');
        return;
      }
      if (!note || note < 1 || note > 5) {
        status.textContent = 'Veuillez sélectionner une note entre 1 et 5 étoiles.';
        status.classList.add('is-error');
        return;
      }
      if (!commentaire) {
        status.textContent = 'Veuillez écrire votre avis.';
        status.classList.add('is-error');
        return;
      }
      publish.disabled = true;
      publish.textContent = 'Envoi...';
      status.textContent = '';
      request(AVIS_API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ commentaire: commentaire, evenement_id: evenementId, note: note })
      }).then(function () {
        if (textarea) textarea.value = '';
        setStars(group, 0);
        status.textContent = 'Avis publié avec succès !';
        status.classList.add('is-success');
        return loadAvis(card);
      }).catch(function (error) {
        status.textContent = error.message || 'Impossible de publier l’avis.';
        status.classList.add('is-error');
      }).finally(function () {
        publish.disabled = false;
        publish.textContent = 'Publier mon avis';
      });
    });

    list.addEventListener('click', function (event) {
      var button = event.target.closest('[data-delete-id]');
      if (!button) return;
      var id = Number(button.dataset.deleteId);
      if (!window.confirm('Supprimer cet avis ?')) return;
      button.disabled = true;
      button.textContent = 'Suppression...';
      request(AVIS_API + '?action=supprimer&id=' + encodeURIComponent(id), { method: 'DELETE' }).then(function () {
        status.textContent = 'Avis supprimé.';
        status.classList.add('is-success');
        return loadAvis(card);
      }).catch(function (error) {
        window.alert(error.message || 'Impossible de supprimer l’avis.');
        button.disabled = false;
        button.textContent = 'Supprimer';
      });
    });
  }

  function findEmptyMessage() {
    var empty = document.querySelector('.ma-empty');
    if (empty) return empty;
    var all = Array.prototype.slice.call(document.querySelectorAll('body *'));
    for (var i = 0; i < all.length; i++) {
      var el = all[i];
      if (el.children.length > 2) continue;
      if (/Vous n'avez pas encore publié d'avis/i.test(el.textContent || '')) {
        var block = el.closest('.ma-empty') || el.parentElement;
        if (block && block !== document.body && block !== document.documentElement) return block;
      }
    }
    return null;
  }

  function isBefore(node, other) {
    if (!node || !other || !node.isConnected || !other.isConnected) return false;
    return node.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING;
  }

  function ensureMesAvis() {
    if (location.pathname.indexOf('/mes-avis') === -1) {
      var card = document.querySelector(CARD_SELECTOR);
      if (card) card.remove();
      var page = document.querySelector('.ma-page');
      if (page) page.style.display = '';
      state.loaded = false;
      return;
    }
    var page = document.querySelector('.ma-page');
    if (!page) return;
    var empty = findEmptyMessage();
    var card = document.querySelector(CARD_SELECTOR);

    if (!card) {
      card = buildMesCard();
      bindCard(card);
      if (empty) {
        page.prepend(card);
      } else {
        page.style.display = 'none';
        page.parentElement.insertBefore(card, page);
      }
      card.dataset.loaded = 'false';
      state.loaded = false;
    } else if (empty) {
      if (card.parentElement !== page || page.firstElementChild !== card) page.prepend(card);
      if (page.style.display === 'none') page.style.display = '';
    } else {
      page.style.display = 'none';
      if (!card.isConnected || card.parentElement !== page.parentElement || card.nextElementSibling !== page) {
        if (card.parentElement === page) card.remove();
        if (card.parentElement !== page.parentElement || card.nextElementSibling !== page) {
          page.parentElement.insertBefore(card, page);
        }
      }
    }

    if (card.dataset.loaded !== 'true') { card.dataset.loaded = 'true';
      var select = card.querySelector('[data-mav-event-select]');
      if (select && !select.options.length) loadEvents(select);
      loadAvis(card);
      state.loaded = true;
    }
  }

  function checkMesAvis() {
    if (location.pathname.indexOf('/mes-avis') === -1) {
      var card = document.querySelector(CARD_SELECTOR);
      if (card) card.remove();
      var page = document.querySelector('.ma-page');
      if (page) page.style.display = '';
      state.loaded = false;
      return;
    }
    ensureMesAvis();
  }

  function start() {
    ensureStyles();
    state.timer = setInterval(checkMesAvis, 500);
    checkMesAvis();
    window.addEventListener('popstate', checkMesAvis);
    window.addEventListener('hashchange', checkMesAvis);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();