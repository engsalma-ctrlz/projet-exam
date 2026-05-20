'use strict';

var STATE = {
  currentTab: 'all',
  debounceTimer: null,
  dashInterval: null,
  selectedEvent: null,
  lastFullIds: {},
  user: null,
  authMode: 'login'
};

var CATEGORY_COLORS = {
  tech: { bg: '#DBEAFE', text: '#1D4ED8', primary: '#2563EB' },
  design: { bg: '#EDE9FE', text: '#6D28D9', primary: '#7C3AED' },
  business: { bg: '#FEF3C7', text: '#B45309', primary: '#EA580C' },
  science: { bg: '#DCFCE7', text: '#15803D', primary: '#16A34A' }
};

async function loadEvents(page) {
  page = page || 1;
  var keyword = valueOf('search-input');
  var category = valueOf('filter-category');
  var hasPlaces = valueOf('filter-places') === '1';
  showSkeletons();
  try {
    var res = await fetch('api/events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ keyword: keyword, category: category, has_places: hasPlaces, tab: STATE.currentTab, page: page })
    });
    var json = await res.json();
    if (!res.ok || !json.success) throw new Error(json.error || 'Erreur API');
    renderEventCards(json.data);
    updateHeroFromEvents(json.data, json.meta);
    if (isOrganizer()) fetchDashboardStats(true);
  } catch (err) {
    showToast('Impossible de charger les evenements.', 'error');
    showGridError(err.message);
  }
}

function renderEventCards(events) {
  var grid = document.getElementById('events-grid');
  if (!events || !events.length) {
    grid.innerHTML = '<div class="panel" style="grid-column:1/-1;text-align:center">Aucun evenement trouve.</div>';
    return;
  }
  grid.innerHTML = events.map(function (e) {
    var pct = parseInt(e.fill_percentage, 10) || 0;
    var full = parseInt(e.available_places, 10) <= 0;
    var warn = pct >= 80 && !full;
    var colors = CATEGORY_COLORS[e.category] || { bg: '#F1F5F9', text: '#334155', primary: '#64748B' };
    var bar = full ? '#DC2626' : warn ? '#F59E0B' : colors.primary;
    return '<article class="card" data-event-id="' + e.id + '">' +
      '<div class="stripe" style="background:' + colors.primary + '"></div>' +
      '<div class="card-body">' +
      '<div><span class="badge" style="background:' + colors.bg + ';color:' + colors.text + '">' + esc(e.category) + '</span> ' +
      (full ? '<span class="badge" style="background:#FEE2E2;color:#DC2626">Complet</span>' : '') +
      (warn ? '<span class="badge" style="background:#FEF3C7;color:#B45309">Quasi plein</span>' : '') + '</div>' +
      '<h3>' + esc(e.title) + '</h3>' +
      '<div class="muted">' + formatDate(e.event_date) + '</div>' +
      '<div class="muted">' + esc(e.location) + '</div>' +
      '<p class="desc">' + esc(e.description) + '</p>' +
      '<div><div class="muted"><span id="places-' + e.id + '">' + e.registered_count + ' / ' + e.capacity + '</span></div>' +
      '<div class="bar"><span id="bar-' + e.id + '" style="width:' + pct + '%;background:' + bar + '"></span></div>' +
      '<div class="muted" id="remaining-' + e.id + '">' + Math.max(0, parseInt(e.available_places, 10)) + ' place(s) restante(s)</div></div>' +
      '<button class="primary" id="btn-' + e.id + '" ' + (full ? 'disabled' : 'onclick="openRegisterModal(' + e.id + ')"') + '>' + (full ? 'Complet' : "S'inscrire") + '</button>' +
      '<a class="muted" href="pdf/report.php?event_id=' + e.id + '" target="_blank">Rapport PDF</a>' +
      '</div></article>';
  }).join('');
}

async function submitCreate() {
  if (!isOrganizer()) {
    showToast('Connectez-vous comme organisateur pour creer un evenement.', 'error');
    openAuthModal('login');
    return;
  }
  var payload = {
    title: valueOf('f-title'),
    description: valueOf('f-description'),
    date: valueOf('f-date'),
    location: valueOf('f-location'),
    capacity: valueOf('f-capacity'),
    category: valueOf('f-category'),
    organizer_email: valueOf('f-email')
  };
  if (!payload.title || !payload.description || !payload.date || !payload.location || !payload.capacity || !payload.category || !payload.organizer_email) {
    showToast('Veuillez remplir tous les champs obligatoires.', 'error');
    return;
  }
  setButtonLoading('btn-create', true, 'Creation...');
  try {
    var res = await fetch('events/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    var json = await res.json();
    if (!res.ok || !json.success) throw new Error(json.error || 'Erreur API');
    showToast(json.message || 'Evenement cree avec succes.', json.mail_sent ? 'success' : 'info');
    if (json.mail_recipient) {
      showToast('Rapport envoye a : ' + json.mail_recipient, 'info');
    }
    ['f-title', 'f-description', 'f-date', 'f-location', 'f-capacity', 'f-category', 'f-email'].forEach(function (id) { document.getElementById(id).value = ''; });
    showSection('events');
    loadEvents();
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    setButtonLoading('btn-create', false);
  }
}

function openRegisterModal(eventId) {
  var card = document.querySelector('[data-event-id="' + eventId + '"]');
  STATE.selectedEvent = eventId;
  document.getElementById('modal-title').textContent = card ? card.querySelector('h3').textContent : 'Inscription';
  document.getElementById('modal-info').textContent = 'Votre ticket PDF sera genere apres validation.';
  document.getElementById('r-name').value = STATE.user ? STATE.user.name : '';
  document.getElementById('r-email').value = STATE.user ? STATE.user.email : '';
  document.getElementById('modal-register').classList.remove('hidden');
}

function closeRegisterModal() {
  document.getElementById('modal-register').classList.add('hidden');
  STATE.selectedEvent = null;
}

function submitRegister() {
  registerToEvent(STATE.selectedEvent, valueOf('r-name'), valueOf('r-email'));
}

async function registerToEvent(eventId, name, email) {
  if (!eventId || !name || !email) {
    showToast('Nom et email sont obligatoires.', 'error');
    return;
  }
  setButtonLoading('btn-register', true, 'Inscription...');
  try {
    var res = await fetch('events/register.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event_id: eventId, name: name, email: email })
    });
    var json = await res.json();
    if (!res.ok || !json.success) throw new Error(json.error || 'Erreur inscription');
    updateCardCapacity(eventId, json);
    closeRegisterModal();
    showToast('Inscription reussie. Ticket PDF genere et email prepare.', 'success');
    if (json.alert_sent) {
      var alertMessage = json.alert_type === 'full'
        ? 'Alerte evenement complet envoyee a : '
        : 'Alerte 80% envoyee a : ';
      showToast(alertMessage + (json.alert_recipient || 'organisateur'), 'info');
    }
    fetchDashboardStats(true);
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    setButtonLoading('btn-register', false);
  }
}

function updateCardCapacity(eventId, data) {
  setText('places-' + eventId, data.registered_count + ' / ' + data.capacity);
  setText('remaining-' + eventId, data.available_places + ' place(s) restante(s)');
  var bar = document.getElementById('bar-' + eventId);
  if (bar) {
    bar.style.width = data.capacity_pct + '%';
    bar.style.background = data.is_full ? '#DC2626' : data.capacity_pct >= 80 ? '#F59E0B' : '#2563EB';
  }
  var btn = document.getElementById('btn-' + eventId);
  if (btn && data.is_full) {
    btn.disabled = true;
    btn.textContent = 'Complet';
  }
}

function debounceSearch() {
  clearTimeout(STATE.debounceTimer);
  STATE.debounceTimer = setTimeout(loadEvents, 400);
}

function startDashboard() {
  if (STATE.dashInterval) clearInterval(STATE.dashInterval);
  fetchDashboardStats();
  STATE.dashInterval = setInterval(fetchDashboardStats, 30000);
}

async function fetchDashboardStats(silent) {
  if (!isOrganizer()) {
    setDashboardLocked(true);
    return;
  }
  setDashboardLocked(false);
  try {
    var res = await fetch('api/stats.php');
    var json = await res.json();
    if (!res.ok || !json.success) throw new Error(json.error || 'Erreur stats');
    animateCounter('h-total', json.summary.total_events);
    animateCounter('h-inscrits', json.summary.total_registered);
    animateCounter('h-new24', json.summary.new_last_24h);
    animateCounter('kpi-total', json.summary.total_registered);
    animateCounter('kpi-new-24h', json.summary.new_last_24h);
    animateCounter('kpi-alertes', json.summary.alert_count);
    setText('kpi-taux', json.summary.avg_fill_pct + '%');
    setText('last-update', 'Mis a jour a ' + new Date().toLocaleTimeString('fr-FR'));
    var fullCount = 0;
    json.per_event.forEach(function (e) {
      if (e.is_full) {
        fullCount++;
        if (!STATE.lastFullIds[e.id] && !silent) showToast(e.title + ' est maintenant complet.', 'info');
        STATE.lastFullIds[e.id] = true;
      }
    });
    animateCounter('h-complets', fullCount);
    renderTop3(json.top3);
  } catch (err) {
    if (!silent) showToast('Dashboard indisponible, nouvelle tentative dans 10s.', 'error');
    if (STATE.dashInterval) clearInterval(STATE.dashInterval);
    setTimeout(startDashboard, 10000);
  }
}

function renderTop3(items) {
  var box = document.getElementById('top-list');
  if (!box) return;
  box.innerHTML = (items || []).map(function (e, i) {
    return '<div class="top-row"><strong>0' + (i + 1) + '</strong><div style="flex:1"><div>' + esc(e.title) + '</div><div class="bar"><span style="width:' + e.fill_pct + '%;background:#2563eb"></span></div></div><strong>' + e.fill_pct + '%</strong></div>';
  }).join('') || '<p class="muted">Aucune donnee.</p>';
}

function updateHeroFromEvents(events, meta) {
  events = events || [];
  var totalRegistered = 0;
  var fullCount = 0;
  events.forEach(function (event) {
    totalRegistered += parseInt(event.registered_count, 10) || 0;
    if ((parseInt(event.available_places, 10) || 0) <= 0) fullCount++;
  });
  animateCounter('h-total', meta && meta.total ? meta.total : events.length);
  animateCounter('h-inscrits', totalRegistered);
  animateCounter('h-complets', fullCount);
}

function showSection(name) {
  if ((name === 'dashboard' || name === 'create') && !isOrganizer()) {
    showToast('Cette section est reservee aux organisateurs.', 'error');
    openAuthModal('login');
    name = 'events';
  }
  ['events', 'dashboard', 'create'].forEach(function (s) {
    document.getElementById('sec-' + s).classList.toggle('hidden', s !== name);
  });
  document.querySelectorAll('.nav-btn').forEach(function (b) {
    b.classList.toggle('active', b.dataset.section === name);
  });
  if (name === 'events') loadEvents();
  if (name === 'dashboard') startDashboard();
}

async function loadCurrentUser() {
  try {
    var res = await fetch('auth/me.php');
    var json = await res.json();
    STATE.user = json.user || null;
  } catch (err) {
    STATE.user = null;
  }
  renderAuthState();
}

function renderAuthState() {
  var logged = !!STATE.user;
  var organizer = isOrganizer();
  document.getElementById('user-pill').classList.toggle('hidden', !logged);
  document.getElementById('btn-open-login').classList.toggle('hidden', logged);
  document.getElementById('btn-open-signup').classList.toggle('hidden', logged);
  document.getElementById('btn-logout').classList.toggle('hidden', !logged);
  if (logged) {
    document.getElementById('user-pill').textContent = STATE.user.name + ' - ' + roleLabel(STATE.user.role);
  }
  document.querySelectorAll('.organizer-only').forEach(function (el) {
    el.classList.toggle('hidden', !organizer);
  });
}

function openAuthModal(mode) {
  setAuthMode(mode || 'login');
  document.getElementById('modal-auth').classList.remove('hidden');
}

function closeAuthModal() {
  document.getElementById('modal-auth').classList.add('hidden');
}

function setAuthMode(mode) {
  STATE.authMode = mode;
  var signup = mode === 'signup';
  document.getElementById('auth-title').textContent = signup ? 'Creer un compte' : 'Connexion';
  document.getElementById('signup-fields').classList.toggle('hidden', !signup);
  document.getElementById('btn-auth-submit').textContent = signup ? 'Creer le compte' : 'Se connecter';
  document.getElementById('auth-tab-login').classList.toggle('active', !signup);
  document.getElementById('auth-tab-signup').classList.toggle('active', signup);
}

async function submitAuth() {
  var signup = STATE.authMode === 'signup';
  var payload = {
    email: valueOf('auth-email'),
    password: valueOf('auth-password')
  };
  if (signup) {
    payload.name = valueOf('auth-name');
    payload.role = valueOf('auth-role') || 'participant';
  }
  setButtonLoading('btn-auth-submit', true, signup ? 'Creation...' : 'Connexion...');
  try {
    var res = await fetch(signup ? 'auth/register.php' : 'auth/login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    var json = await res.json();
    if (!res.ok || !json.success) throw new Error(json.error || 'Erreur authentification');
    STATE.user = json.user;
    renderAuthState();
    closeAuthModal();
    showToast(signup ? 'Compte cree avec succes.' : 'Connexion reussie.', 'success');
    if (isOrganizer()) fetchDashboardStats(true);
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    setButtonLoading('btn-auth-submit', false);
  }
}

async function logout() {
  try {
    await fetch('auth/logout.php', { method: 'POST' });
  } catch (err) {}
  STATE.user = null;
  renderAuthState();
  showSection('events');
  showToast('Deconnexion effectuee.', 'success');
}

function isOrganizer() {
  return STATE.user && STATE.user.role === 'organizer';
}

function roleLabel(role) {
  return role === 'organizer' ? 'Organisateur' : 'Participant';
}

function setDashboardLocked(locked) {
  var lock = document.getElementById('dashboard-lock');
  if (lock) lock.classList.toggle('hidden', !locked);
}

function showSkeletons() {
  document.getElementById('events-grid').innerHTML = '<div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div>';
}

function showGridError(message) {
  document.getElementById('events-grid').innerHTML = '<div class="panel" style="grid-column:1/-1;text-align:center;color:#dc2626">' + esc(message) + '</div>';
}

function showToast(message, type) {
  var t = document.createElement('div');
  t.className = 'toast ' + (type || 'info');
  t.textContent = message;
  document.getElementById('toast-container').appendChild(t);
  setTimeout(function () { t.remove(); }, 3800);
}

function setButtonLoading(id, loading, text) {
  var btn = document.getElementById(id);
  if (!btn) return;
  if (loading) {
    btn.dataset.original = btn.textContent;
    btn.textContent = text || 'Chargement...';
    btn.disabled = true;
  } else {
    btn.textContent = btn.dataset.original || btn.textContent;
    btn.disabled = false;
  }
}

function animateCounter(id, target) {
  var el = document.getElementById(id);
  if (!el) return;
  el.textContent = target;
}

function formatDate(dateStr) {
  if (!dateStr) return '-';
  return new Date(dateStr.replace(' ', 'T')).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
}

function valueOf(id) {
  var el = document.getElementById(id);
  return el ? el.value.trim() : '';
}

function setText(id, text) {
  var el = document.getElementById(id);
  if (el) el.textContent = text;
}

function esc(str) {
  return String(str == null ? '' : str).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
  });
}

document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.nav-btn').forEach(function (btn) {
    btn.addEventListener('click', function () { showSection(btn.dataset.section); });
  });
  document.querySelectorAll('.tab-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      STATE.currentTab = btn.dataset.tab;
      document.querySelectorAll('.tab-btn').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      loadEvents();
    });
  });
  document.getElementById('modal-register').addEventListener('click', function (e) {
    if (e.target === e.currentTarget) closeRegisterModal();
  });
  document.getElementById('modal-auth').addEventListener('click', function (e) {
    if (e.target === e.currentTarget) closeAuthModal();
  });
  loadCurrentUser().then(function () {
    loadEvents();
    fetchDashboardStats(true);
  });
});
