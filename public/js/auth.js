// Login and registration. The server decides the role and where to go next.
import { $, api, setCsrf, handleForm, passwordField, render, html, icon } from './core.js';

render($('#login-pw'), passwordField('password', 'Fjalëkalimi', { complete: 'current-password' }));
render($('#register-pw'), html`${passwordField('password', 'Fjalëkalimi', { hint: 'Të paktën 8 karaktere.' })}${passwordField('password_confirm', 'Përsërit fjalëkalimin')}`);
// both forms have a "password" field: keep ids unique
for (const el of $('#register-pw').querySelectorAll('[id],[for]')) {
  if (el.id) el.id = `r-${el.id}`;
  if (el.htmlFor) el.htmlFor = `r-${el.htmlFor}`;
}

const tabs = { login: $('#tab-login'), register: $('#tab-register') };
function show(mode) {
  for (const [name, tab] of Object.entries(tabs)) {
    tab.setAttribute('aria-selected', name === mode);
    tab.tabIndex = name === mode ? 0 : -1;
    $(`#${name}`).hidden = name !== mode;
  }
}
for (const [name, tab] of Object.entries(tabs)) {
  tab.onclick = () => show(name);
  tab.onkeydown = e => {
    if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
    const other = name === 'login' ? 'register' : 'login';
    show(other);
    tabs[other].focus();
  };
}
show(location.hash === '#register' ? 'register' : 'login');

/** A fresh token right before sending, so a page left open all day still works. */
async function send(resource, body) {
  setCsrf((await api('/api/auth')).csrf);
  const r = await api('/api/auth', resource, { method: 'POST', body });
  location.replace(r.redirect);
  await new Promise(() => {}); // keep the button disabled until the next page opens
}

handleForm($('#login'), async values => {
  const box = $('#login-error');
  box.hidden = true;
  try { await send('login', values); }
  catch (e) { render(box, html`${icon('alert')}<span>${e.message}</span>`); box.hidden = false; }
});
handleForm($('#register'), values => send('register', values));

// Already signed in: go straight to the dashboard.
api('/api/auth').then(s => { if (s.redirect) location.replace(s.redirect); }).catch(() => {});

// Install button, only where the browser supports it.
addEventListener('beforeinstallprompt', e => {
  e.preventDefault();
  const box = $('#install');
  box.hidden = false;
  $('button', box).onclick = async () => { box.hidden = true; await e.prompt(); };
});
