// Shared by every page: safe HTML, API calls, formatting, dialogs, toasts.

export const $ = (selector, root = document) => root.querySelector(selector);

// ---- Safe HTML -----------------------------------------------------------
// html`<b>${name}</b>` escapes every value. Only the result of another html``
// call (or an array of them) is inserted as markup.
class Markup { constructor(s) { this.s = s; } toString() { return this.s; } }
const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
const escape = v => v instanceof Markup ? v.s
  : Array.isArray(v) ? v.map(escape).join('')
  : v === null || v === undefined || v === false ? ''
  : String(v).replace(/[&<>"']/g, c => entities[c]);
export const html = (parts, ...values) => new Markup(parts.reduce((out, part, i) => out + escape(values[i - 1]) + part));
export const render = (element, markup) => { element.innerHTML = escape(markup); return element; };
export const icon = name => html`<svg class="i" aria-hidden="true"><use href="/icons/sprite.svg#${name}"></use></svg>`;

// ---- API -----------------------------------------------------------------
const csrfTag = $('meta[name=csrf]');
let csrf = csrfTag?.content ?? '';
export const setCsrf = token => { csrf = token; };

export class ApiError extends Error {
  constructor(message, status, data) { super(message); this.status = status; this.data = data ?? {}; }
}

/** api('/api/admin', 'members', {query: {page: 2}}) */
export async function api(path, resource, { method = 'GET', query = {}, body, signal } = {}) {
  const url = new URL(path, location.origin);
  if (resource) url.searchParams.set('resource', resource);
  for (const [k, v] of Object.entries(query)) if (v !== '' && v !== null && v !== undefined) url.searchParams.set(k, v);
  let res;
  try {
    res = await fetch(url, {
      method, signal, credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', ...(method === 'GET' ? {} : { 'X-CSRF-Token': csrf }) },
      body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
    });
  } catch (e) {
    if (e.name === 'AbortError') throw e;
    throw new ApiError('Nuk ka lidhje me serverin. Kontrollo internetin dhe provo përsëri.', 0);
  }
  const data = await res.json().catch(() => null);
  if (res.status === 401 && csrfTag) { location.replace('/'); throw new DOMException('signed out', 'AbortError'); }
  if (!res.ok || data === null) throw new ApiError(data?.error ?? 'Serveri nuk u përgjigj si duhet. Provo përsëri.', res.status, data);
  return data;
}

/** Runs fn and shows any problem as a toast. Cancelled requests stay silent. */
export const guard = fn => async (...args) => {
  try { return await fn(...args); } catch (e) { if (e.name !== 'AbortError') { toast(e.message, true); if (!(e instanceof ApiError)) console.error(e); } }
};

export async function logout() {
  await api('/api/auth', 'logout', { method: 'POST' });
  location.replace('/');
}

// ---- Formatting ----------------------------------------------------------
const euro = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const money = v => `${euro.format(Number(v))} €`;
export const fmtDate = d => d ? d.slice(0, 10).split('-').reverse().join('.') : '–';
export const fmtTime = d => d ? d.slice(11, 16) : '–';
export const fmtMinutes = m => m >= 60 ? `${Math.floor(m / 60)} orë${m % 60 ? ` ${m % 60} min` : ''}` : `${m} min`;
export const duration = (from, to) => to ? fmtMinutes(Math.max(0, Math.round((new Date(to.replace(' ', 'T')) - new Date(from.replace(' ', 'T'))) / 60000))) : '–';
const pad = n => String(n).padStart(2, '0');
export const today = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; };
export const daysText = n => n === 0 ? 'skadon sot' : n === 1 ? 'edhe 1 ditë' : `edhe ${n} ditë`;
export const METHODS = { cash: 'Para në dorë', bank_transfer: 'Transfer bankar', card: 'Kartelë' };
const monthNames = ['janar', 'shkurt', 'mars', 'prill', 'maj', 'qershor', 'korrik', 'gusht', 'shtator', 'tetor', 'nëntor', 'dhjetor'];
const dayNames = ['e diel', 'e hënë', 'e martë', 'e mërkurë', 'e enjte', 'e premte', 'e shtunë'];
export const monthName = () => monthNames[new Date().getMonth()];
export const longDate = (d = new Date()) => `${dayNames[d.getDay()]}, ${d.getDate()} ${monthNames[d.getMonth()]} ${d.getFullYear()}`;

export function badge(m) {
  const soon = m.status === 'active' && Number(m.days_left) <= 7;
  const [cls, ic, text] = soon ? ['expiring', 'clock', 'Skadon së shpejti']
    : { active: ['active', 'check', 'Aktiv'], expired: ['expired', 'ban', 'Skaduar'], pending: ['pending', 'hourglass', 'Pa pagesë'] }[m.status];
  return html`<span class="badge ${cls}">${icon(ic)}${text}</span>`;
}

// ---- Small pieces --------------------------------------------------------
export const skeleton = (n = 5) => html`<div class="skel" aria-label="Duke ngarkuar">${Array.from({ length: n }, () => html`<i></i>`)}</div>`;
export const empty = (ic, title, text, action = '') => html`<div class="empty">${icon(ic)}<b>${title}</b>${text}${action && html`<br>${action}`}</div>`;
export const debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

export function pager({ page, per_page, total }) {
  const last = Math.max(1, Math.ceil(total / per_page));
  if (last === 1) return '';
  return html`<div class="pager">
    <button type="button" class="icon-btn" data-page="${page - 1}" ${page <= 1 ? html`disabled` : ''} aria-label="Faqja e mëparshme">${icon('left')}</button>
    <span>Faqja ${page} nga ${last}</span>
    <button type="button" class="icon-btn" data-page="${page + 1}" ${page >= last ? html`disabled` : ''} aria-label="Faqja tjetër">${icon('right')}</button></div>`;
}

let toasts;
export function toast(message, bad = false) {
  if (!toasts) {
    toasts = Object.assign(document.createElement('div'), { className: 'toasts' });
    toasts.setAttribute('role', 'status');
    toasts.setAttribute('aria-live', 'polite');
    if (toasts.showPopover) toasts.popover = 'manual';
    document.body.append(toasts);
  }
  // As a popover it stays visible above an open dialog.
  if (toasts.popover) { if (toasts.matches(':popover-open')) toasts.hidePopover(); toasts.showPopover(); }
  const t = render(Object.assign(document.createElement('div'), { className: bad ? 'toast bad' : 'toast' }), html`${icon(bad ? 'alert' : 'check')}<span>${message}</span>`);
  toasts.append(t);
  setTimeout(() => { t.remove(); if (!toasts.children.length && toasts.popover) toasts.hidePopover(); }, bad ? 7000 : 3800);
}

// ---- Forms ---------------------------------------------------------------
function clearErrors(form) {
  form.querySelectorAll('.err').forEach(e => e.remove());
  form.querySelectorAll('[aria-invalid]').forEach(e => { e.removeAttribute('aria-invalid'); e.removeAttribute('aria-describedby'); });
}
function showError(form, error) {
  const input = error.data?.field && form.elements[error.data.field === 'user_id' ? 'member' : error.data.field];
  const field = input?.closest?.('.field');
  if (!field) { toast(error.message, true); return; }
  const id = `err-${error.data.field}`;
  field.append(render(Object.assign(document.createElement('small'), { className: 'err', id }), html`${error.message}`));
  input.setAttribute('aria-invalid', 'true');
  input.setAttribute('aria-describedby', id);
  input.focus();
}

/** Sends a form once per click, shows errors next to the field they belong to. */
export function handleForm(form, send) {
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const button = e.submitter ?? form.querySelector('button:not([type=button])');
    if (form.dataset.busy) return;
    clearErrors(form);
    form.dataset.busy = '1';
    button.disabled = true;
    try { await send(Object.fromEntries(new FormData(form)), form); }
    catch (err) { if (err.name !== 'AbortError') { button.disabled = false; err instanceof ApiError ? showError(form, err) : (toast('Diçka nuk funksionoi. Provo përsëri.', true), console.error(err)); } }
    finally { delete form.dataset.busy; button.disabled = false; }
  });
}

export const passwordField = (name, label, { hint = '', complete = 'new-password', required = true } = {}) => html`
  <div class="field"><label for="f-${name}">${label}</label>
    <span class="pw"><input id="f-${name}" type="password" name="${name}" autocomplete="${complete}" maxlength="72" ${required ? html`required` : ''} ${complete === 'new-password' ? html`minlength="8"` : ''}>
    <button type="button" class="icon-btn" data-eye aria-label="Shfaq fjalëkalimin" aria-pressed="false">${icon('eye')}</button></span>
    ${hint && html`<small>${hint}</small>`}</div>`;

document.addEventListener('click', e => {
  const eye = e.target.closest?.('[data-eye]');
  if (!eye) return;
  const input = eye.previousElementSibling;
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  eye.setAttribute('aria-pressed', show);
  render(eye, icon(show ? 'eyeoff' : 'eye'));
});

// ---- Dialogs -------------------------------------------------------------
function openDialog(markup, slim) {
  const d = render(document.createElement('dialog'), markup);
  if (slim) d.className = 'slim';
  d.setAttribute('aria-labelledby', 'dlg-title');
  d.addEventListener('click', e => { if (e.target.closest('[data-close]')) d.close(); });
  d.addEventListener('close', () => d.remove());
  document.body.append(d);
  d.showModal();
  return d;
}

/** Opens a form in a dialog. `send` gets the values; the dialog closes when it succeeds. */
export function formDialog({ title, body, submit, send, ready }) {
  const d = openDialog(html`<form novalidate><div class="dlg-head"><h2 id="dlg-title">${title}</h2>
    <button type="button" class="icon-btn" data-close aria-label="Mbyll">${icon('x')}</button></div>
    <div class="dlg-body">${body}</div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Anulo</button><button class="btn primary">${submit}</button></div></form>`);
  const form = $('form', d);
  handleForm(form, async values => { await send(values, form); d.close(); });
  ready?.(form);
  (form.querySelector('[autofocus]') ?? form.querySelector('.dlg-body input:not([type=hidden]), .dlg-body select'))?.focus();
  return d;
}

/** Asks before something that cannot be undone. Resolves to true or false. */
export function confirmDialog({ title, text, action }) {
  return new Promise(resolve => {
    const d = openDialog(html`<form method="dialog"><div class="dlg-head"><h2 id="dlg-title">${title}</h2></div>
      <div class="dlg-body"><p>${text}</p></div>
      <div class="dlg-foot"><button class="btn" value="no" autofocus>Jo, kthehu</button><button class="btn danger" value="yes">${action}</button></div></form>`, true);
    d.addEventListener('close', () => resolve(d.returnValue === 'yes'));
  });
}

// ---- Hash router ---------------------------------------------------------
/** routes: {name: (view, {id, query, signal}) => ...}; '#member/12?tab=x' -> name 'member', id '12' */
export function startRouter(view, routes, home, navOf = {}) {
  let controller;
  async function go() {
    const [path, search = ''] = location.hash.slice(1).split('?');
    const [name, id] = path.split('/');
    if (!Object.hasOwn(routes, name)) { history.replaceState(null, '', `#${home}`); return go(); }
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;
    document.querySelectorAll('nav a[href^="#"], .side-foot a').forEach(a =>
      a.getAttribute('href') === `#${navOf[name] ?? name}` ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
    scrollTo(0, 0);
    try { await routes[name](view, { id, query: Object.fromEntries(new URLSearchParams(search)), signal }); }
    catch (e) {
      if (e.name === 'AbortError' || signal.aborted) return;
      if (!(e instanceof ApiError)) console.error(e);
      render(view, html`<div class="card">${empty('alert', 'Faqja nuk u ngarkua', e instanceof ApiError ? e.message : 'Diçka nuk funksionoi.', html`<button type="button" class="btn" data-retry>Provo përsëri</button>`)}</div>`);
      $('[data-retry]', view).onclick = go;
    }
  }
  addEventListener('hashchange', () => { document.querySelectorAll('dialog[open]').forEach(d => d.close()); go().then(() => view.focus({ preventScroll: true })); });
  go();
  return go;
}

document.addEventListener('click', e => {
  if (e.target.closest?.('[data-logout]')) guard(logout)();
  if (e.target.closest?.('.skip')) { e.preventDefault(); $('#view').focus(); } // not a route
});
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
