(() => {
  const registrationEndpoint = /\/api\/membres\.php(?:\?|$)/;
  const cinFieldId = 'atia-registration-cin';

  function cinValue() {
    return document.getElementById(cinFieldId)?.value.trim() || '';
  }

  function attachCinField() {
    if (!/\/demande-adhesion\/?$/.test(window.location.pathname)) return;
    const telephone = document.getElementById('tel');
    const telephoneField = telephone?.closest('.field');
    if (!telephoneField || document.getElementById(cinFieldId)) return;

    const field = document.createElement('div');
    field.className = 'field';
    const label = document.createElement('label');
    label.className = 'field-label';
    label.htmlFor = cinFieldId;
    label.textContent = 'Numéro CIN (optionnel)';
    const input = document.createElement('input');
    input.className = 'field-input';
    input.id = cinFieldId;
    input.name = 'cinNumero';
    input.type = 'text';
    input.inputMode = 'numeric';
    input.autocomplete = 'off';
    input.maxLength = 8;
    input.placeholder = '8 chiffres';
    input.setAttribute('aria-describedby', `${cinFieldId}-error`);
    const error = document.createElement('p');
    error.className = 'field-error';
    error.id = `${cinFieldId}-error`;
    error.hidden = true;

    input.addEventListener('input', () => {
      input.value = input.value.replace(/\D/g, '').slice(0, 8);
      error.hidden = true;
      input.removeAttribute('aria-invalid');
    });
    input.addEventListener('blur', () => {
      const value = cinValue();
      if (value && !/^\d{8}$/.test(value)) {
        error.textContent = 'Le numéro CIN doit contenir exactement 8 chiffres.';
        error.hidden = false;
        input.setAttribute('aria-invalid', 'true');
      }
    });
    field.append(label, input, error);
    telephoneField.insertAdjacentElement('afterend', field);
  }

  function isRegistrationRequest(url) {
    const value = String(url || '');
    return registrationEndpoint.test(value) && /(?:\?|&)action=ajouter(?:&|$)/.test(value);
  }

  const originalOpen = XMLHttpRequest.prototype.open;
  XMLHttpRequest.prototype.open = function (method, url, ...rest) {
    this.__atiaMembershipRegistration = isRegistrationRequest(url);
    return originalOpen.call(this, method, url, ...rest);
  };

  const originalSend = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.send = function (body) {
    if (this.__atiaMembershipRegistration && typeof body === 'string') {
      try {
        const payload = JSON.parse(body);
        payload.cinNumero = cinValue();
        body = JSON.stringify(payload);
      } catch (error) {
        console.error('Impossible de préparer les données CIN de la demande.', error);
      }
    }
    return originalSend.call(this, body);
  };

  const observer = new MutationObserver(attachCinField);
  observer.observe(document.documentElement, { childList: true, subtree: true });
  attachCinField();
})();
