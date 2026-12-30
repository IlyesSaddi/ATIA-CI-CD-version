(function () {
  'use strict';

  var TOKEN_KEY = 'myToken';
  var LOGIN_URL = new URL('login', document.baseURI).href;

  function isValidToken(token) {
    if (!token) return false;
    var parts = token.split('.');
    if (parts.length !== 3) return false;
    try {
      var payloadBase64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
      while (payloadBase64.length % 4) payloadBase64 += '=';
      var binary = atob(payloadBase64);
      var payload = JSON.parse(decodeURIComponent(escape(binary)));
      if (payload && typeof payload.exp === 'number' && payload.exp * 1000 <= Date.now()) return false;
      return true;
    } catch (e) {
      return false;
    }
  }

  function hasValidToken() {
    return isValidToken(localStorage.getItem(TOKEN_KEY));
  }

  function redirectToLogin() {
    localStorage.removeItem(TOKEN_KEY);
    var path = window.location.pathname.replace(/\/+$/, '');
    var loginPath = new URL(LOGIN_URL).pathname.replace(/\/+$/, '');
    if (path !== loginPath) window.location.replace(LOGIN_URL);
  }

  function isAdminApiUrl(url) {
    if (typeof url !== 'string') return false;
    if (url.indexOf('/api/auth.php') !== -1) return false;
    return url.indexOf('/api/') !== -1;
  }

  function guard(url) {
    if (isAdminApiUrl(url) && !hasValidToken()) {
      redirectToLogin();
      return false;
    }
    return true;
  }

  var xhrOpen = XMLHttpRequest.prototype.open;
  XMLHttpRequest.prototype.open = function (method, url) {
    try { this.__atiaUrl = url; } catch (e) {}
    return xhrOpen.apply(this, arguments);
  };

  var xhrSend = XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.send = function (body) {
    if (!guard(this.__atiaUrl)) return;
    return xhrSend.apply(this, arguments);
  };

  var xhrAddListener = XMLHttpRequest.prototype.addEventListener;
  XMLHttpRequest.prototype.addEventListener = function (type, listener, options) {
    if (type === 'readystatechange' || type === 'load' || type === 'error') {
      var wrapped = function (event) {
        try {
          var xhr = event.target;
          if (xhr && xhr.status === 401 && isAdminApiUrl(xhr.__atiaUrl)) redirectToLogin();
        } catch (e) {}
        return listener(event);
      };
      return xhrAddListener.call(this, type, wrapped, options);
    }
    return xhrAddListener.call(this, type, listener, options);
  };

  var nativeFetch = window.fetch;
  if (nativeFetch) {
    window.fetch = function (input, init) {
      var url = typeof input === 'string' ? input : (input && input.url) || '';
      if (!guard(url)) {
        return Promise.reject(new DOMException('Authentication required', 'SecurityError'));
      }
      return nativeFetch.apply(this, arguments).then(function (response) {
        if (response.status === 401 && isAdminApiUrl(url)) redirectToLogin();
        return response;
      });
    };
  }
})();