const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmtDate = d => d ? d.slice(0, 10).split('-').reverse().join('.') : '';
const fmtTime = d => d ? fmtDate(d) + ' ' + d.slice(11, 16) : '';

async function api(resource, {method = 'GET', body} = {}, base = 'client_api.php') {
  const res = await fetch(`${base}?resource=${resource}`, {
    method, headers: {'Content-Type': 'application/json'},
    body: body ? JSON.stringify(body) : undefined,
  });
  let data = null, text = '';
  try { text = await res.text(); data = JSON.parse(text); } catch {}
  if (!data || !res.ok) {
    const detail = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
    throw new Error(data?.error || `Gabim ${res.status}: ${detail || 'përgjigje bosh nga serveri'}`);
  }
  return data;
}
function toast(msg, error = false) {
  const t = $('#toast');
  t.textContent = msg; t.className = 'show' + (error ? ' error' : '');
  clearTimeout(toast.t); toast.t = setTimeout(() => t.className = '', error ? 8000 : 3200);
}
const guard = fn => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message, true); } };

function showAuth() { $('#auth').hidden = false; $('#dash').hidden = true; $('#who').hidden = true; }

// Kyçje / regjistrim
function setMode(mode) {
  document.querySelectorAll('#auth [data-mode]').forEach(x => x.classList.toggle('on', x.dataset.mode === mode));
  $('#loginForm').hidden = mode !== 'login';
  $('#registerForm').hidden = mode !== 'register';
}
document.querySelectorAll('#auth [data-mode]').forEach(b => b.onclick = () => setMode(b.dataset.mode));
// Një kyçje e vetme: serveri vendos nëse je admin apo klient
$('#loginForm').onsubmit = guard(async e => {
  e.preventDefault();
  const r = await api('login', {method: 'POST', body: Object.fromEntries(new FormData(e.target))}, 'login.php');
  e.target.reset();
  if (r.role === 'admin') { location.href = 'admin.html'; return; }
  await loadPortal();
});
$('#registerForm').onsubmit = guard(async e => {
  e.preventDefault();
  await api('register', {method: 'POST', body: Object.fromEntries(new FormData(e.target))});
  e.target.reset(); toast('Llogaria u krijua. Mirë se erdhe!'); await loadPortal();
});
$('#logout').onclick = guard(async () => { await api('logout'); showAuth(); });

// Skedat e portalit
document.querySelectorAll('#dashTabs [data-tab]').forEach(b => b.onclick = () => {
  document.querySelectorAll('#dashTabs [data-tab]').forEach(x => x.classList.toggle('on', x === b));
  document.querySelectorAll('.cpanel').forEach(p => p.hidden = p.id !== 'tab-' + b.dataset.tab);
});

async function loadPortal() {
  const m = await api('me');
  const aktiv = m.statusi === 'Aktiv';
  $('#whoName').textContent = m.emri;
  $('#statusCard').innerHTML = `
    <div class="status-top">
      <div><small>Mirësevjen</small><h2>${esc(m.emri)} ${esc(m.mbiemri)}</h2></div>
      <span class="badge ${m.statusi}">${m.statusi}</span>
    </div>
    <div class="info">
      <div><small>Plani</small><b>${esc(m.plani)}</b></div>
      <div><small>Skadon më</small><b>${fmtDate(m.data_skadimit)}</b></div>
      <div><small>Ditë të mbetura</small><b>${aktiv ? m.ditet_mbetura : 0}</b></div>
      <div><small>Trajneri</small><b>${esc(m.trajneri) || '–'}</b></div>
    </div>
    ${aktiv ? '' : '<p class="hint">Anëtarësimi nuk është aktiv. Kryej pagesën në sallë dhe stafi do ta aktivizojë.</p>'}`;
  $('#phoneInput').value = m.telefoni || '';
  $('#auth').hidden = true; $('#dash').hidden = false; $('#who').hidden = false;

  const [pay, ins] = await Promise.all([api('payments'), api('checkins')]);
  $('#payBody').innerHTML = pay.length ? pay.map(p =>
    `<tr><td data-label="Data">${fmtDate(p.data_pageses)}</td><td data-label="Shuma">${Number(p.shuma).toFixed(2)} €</td><td data-label="Metoda">${esc(p.metoda)}</td></tr>`).join('')
    : '<tr><td colspan="3" class="empty">Nuk ka pagesa ende.</td></tr>';
  $('#inBody').innerHTML = ins.length ? ins.map(i => `<tr><td data-label="Koha">${fmtTime(i.koha)}</td></tr>`).join('')
    : '<tr><td class="empty">Nuk ka hyrje të regjistruara.</td></tr>';
}

$('#phoneForm').onsubmit = guard(async e => {
  e.preventDefault();
  await api('me', {method: 'PUT', body: {telefoni: $('#phoneInput').value}});
  toast('Telefoni u ruajt');
});
$('#passForm').onsubmit = guard(async e => {
  e.preventDefault();
  await api('password', {method: 'POST', body: Object.fromEntries(new FormData(e.target))});
  e.target.reset(); toast('Fjalëkalimi u ndryshua');
});

// Fillimi
(async () => {
  try { const plans = await api('plans');
    $('#planSelect').innerHTML = plans.map(p => `<option value="${p.id}">${esc(p.emri)} – ${p.cmimi} € (${p.ditet} ditë)</option>`).join('');
  } catch (e) { toast(e.message, true); }
  try { await loadPortal(); } catch { showAuth(); }
})();
