/**
 * Shared by the NextStep pages: a small fetch wrapper for the PHP API (adds
 * the bearer token kept in localStorage, sends/receives JSON), session
 * helpers, and the logged-in/out links in the page header.
 *
 * Load it before the page's own scripts.
 */
const Api = (() => {
  const TOKEN_KEY = 'sc_token';
  const USER_KEY = 'sc_user';

  function getToken() {
    return localStorage.getItem(TOKEN_KEY);
  }

  function getUser() {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? JSON.parse(raw) : null;
  }

  function setSession(token, user) {
    localStorage.setItem(TOKEN_KEY, token);
    localStorage.setItem(USER_KEY, JSON.stringify(user));
  }

  function clearSession() {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    // A test result kept for this browser session belongs to whoever just logged out.
    sessionStorage.removeItem('nextStepDesireResults');
    sessionStorage.removeItem('nextStepSkillTestResult');
    sessionStorage.removeItem('nextStepChat');
  }

  async function request(method, path, body) {
    const headers = { Accept: 'application/json' };
    const token = getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    let fetchBody = body;
    if (body && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      fetchBody = JSON.stringify(body);
    }

    const res = await fetch(`/api${path}`, { method, headers, body: fetchBody });
    const text = await res.text();
    let data = null;
    try {
      data = text ? JSON.parse(text) : null;
    } catch (e) {
      // Not JSON, e.g. a web-server error page; the status below still tells what happened.
    }

    if (res.status === 401 && token) {
      // The token expired or was revoked (e.g. the account was banned).
      clearSession();
    }

    if (!res.ok) {
      const err = new Error(data?.message || `Request failed (${res.status})`);
      err.status = res.status;
      err.data = data;
      throw err;
    }

    return data;
  }

  async function logout() {
    try {
      if (getToken()) await request('POST', '/logout');
    } catch (e) {
      // Logging out locally is what matters; the token may already be gone.
    }
    clearSession();
    window.location.href = 'index.html';
  }

  return {
    get: (path) => request('GET', path),
    post: (path, body) => request('POST', path, body),
    put: (path, body) => request('PUT', path, body),
    del: (path) => request('DELETE', path),
    getToken,
    getUser,
    setSession,
    clearSession,
    logout,
  };
})();

/** Send logged-out visitors to the login page, then back here afterwards. */
function requireLogin() {
  if (!Api.getToken()) {
    sessionStorage.setItem('nextStepAfterLogin', window.location.pathname.replace(/^\//, '') + window.location.search);
    window.location.href = 'login.html';
    return false;
  }
  return true;
}

function requireAdmin() {
  if (!requireLogin()) return false;
  const user = Api.getUser();
  if (!user || user.role !== 'admin') {
    window.location.href = 'index.html';
    return false;
  }
  return true;
}

/** Escape text for safe use inside innerHTML. */
function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/*
 * Header: add "ملفي" + "نتائجي" / "لوحة الإدارة" / login-logout links to the page's nav,
 * and fill in the user badge on the home page. Runs right away: the script
 * tag sits after the header, so it's already in the page.
 */
(function () {
  const user = Api.getToken() ? Api.getUser() : null;
  const nav = document.querySelector('[data-nav]');
  const here = window.location.pathname.split('/').pop() || 'index.html';

  function addLink(href, text, onClick) {
    if (!nav) return;
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    if (href === here) a.classList.add('active');
    if (onClick) {
      a.addEventListener('click', (e) => {
        e.preventDefault();
        onClick();
      });
    }
    nav.appendChild(a);
  }

  if (user && user.role === 'admin') addLink('admin.html', 'لوحة الإدارة');
  else if (user) {
    addLink('profile.html', 'ملفي');
    addLink('my-results.html', 'نتائجي');
  }

  // The home page has its own user badge and logout button in .header-left.
  const pill = document.querySelector('.user-pill');
  const logoutBtn = document.querySelector('.header-left .icon-btn');

  if (pill) {
    if (user) {
      pill.querySelector('.user-avatar').textContent = (user.name || '?').trim().charAt(0).toUpperCase();
      pill.querySelector('.user-email').textContent = user.email;
    } else {
      pill.style.display = 'none';
    }
  }

  if (logoutBtn) {
    if (user) logoutBtn.addEventListener('click', Api.logout);
    else logoutBtn.style.display = 'none';
  }

  if (user && !logoutBtn) addLink('#', 'تسجيل الخروج', Api.logout);
  if (!user) addLink('login.html', 'تسجيل الدخول');
})();
