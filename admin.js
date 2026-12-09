const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let members = [], trainers = [];

// Komunikimi Frontend -> PHP (api.php) -> MySQL
async function api(resource, {method = 'GET', body, params = ''} = {}) {
  const res = await fetch(`api.php?resource=${resource}${params}`, {
    method, headers: {'Content-Type': 'application/json'},
    body: body ? JSON.stringify(body) : undefined,
  });
  let data = null, text = '';
  try { text = await res.text(); data = JSON.parse(text); } catch {}
  if (res.status === 401 && resource !== 'auth') { showLogin(); throw new Error('Sesioni skadoi. Kyçu përsëri.'); }
  if (!data || !res.ok) {
    const detail = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
    throw new Error(data?.error || `Gabim ${res.status}: ${detail || 'përgjigje bosh nga serveri'}`);
  }
  return data;
}
function toast(msg, error = false) {
  const t = $('#toast');
  t.textContent = msg; t.className = 'show' + (error ? ' error' : '');
  clearTimeout(toast.t); toast.t = setTimeout(() => t.className = '', error ? 10000 : 3200);
}
const guard = fn => async (...a) => { try { await fn(...a); } catch (e) { toast(e.message, true); } };
const fmtDate = d => d ? d.slice(0, 10).split('-').reverse().join('.') : '';
const fmtTime = d => d ? fmtDate(d) + ' ' + d.slice(11, 16) : '';

// ---- Kyçja ----
function showLogin() { location.replace('index.html'); }
function showApp(admin) { $('#login').hidden = true; $('#app').hidden = false; $('#adminName').textContent = admin; refresh(); }
$('#loginForm').onsubmit = async e => {
  e.preventDefault();
  try {
    const r = await api('auth', {method: 'POST', body: Object.fromEntries(new FormData(e.target))});
    e.target.reset(); showApp(r.admin);
  } catch (err) { toast(err.message, true); }
};
$('#logout').onclick = async () => { await api('auth', {method: 'DELETE'}); showLogin(); };

// ---- Navigimi ----
document.querySelectorAll('.tab').forEach(b => b.onclick = () => {
  document.querySelectorAll('.tab, .panel').forEach(el => el.classList.remove('active'));
  b.classList.add('active'); $('#' + b.dataset.tab).classList.add('active'); refresh();
});
document.querySelectorAll('[data-close]').forEach(b => b.onclick = () => b.closest('dialog').close());

// ---- Paneli ----
const loadStats = guard(async () => {
  const s = await api('stats');
  $('#stats').innerHTML = `
    <div class="stat"><b>${s.gjithsej}</b><span>Anëtarë gjithsej</span></div>
    <div class="stat"><b>${s.aktiv}</b><span>Aktivë</span></div>
    <div class="stat"><b>${s.skaduar}</b><span>Të skaduar</span></div>
    <div class="stat"><b>${s.ardhje_sot}</b><span>Hyrje sot</span></div>
    <div class="stat"><b>${s.trajnere}</b><span>Trajnerë</span></div>
    <div class="stat"><b>${s.te_ardhura_muaji.toFixed(2)} €</b><span>Të ardhura këtë muaj</span></div>`;
  $('#expiringBody').innerHTML = s.skadojne_se_shpejti.length
    ? s.skadojne_se_shpejti.map(x => `<tr><td data-label="Anëtari">${esc(x.emri)}</td><td data-label="Skadon më">${fmtDate(x.data_skadimit)}</td></tr>`).join('')
    : '<tr><td class="empty">Asnjë anëtarësim nuk skadon këtë javë.</td></tr>';
});

// ---- Anëtarët ----
const loadMembers = guard(async () => {
  members = await api('members', {params: `&q=${encodeURIComponent($('#search').value)}`});
  $('#membersBody').innerHTML = members.length ? members.map(m => `
    <tr><td data-label="Anëtari"><b>${esc(m.emri)} ${esc(m.mbiemri)}</b></td><td data-label="Email">${esc(m.email)}</td><td data-label="Plani">${esc(m.plani)}</td>
    <td data-label="Trajneri">${esc(m.trajneri) || '–'}</td><td data-label="Skadon">${fmtDate(m.data_skadimit)}</td>
    <td data-label="Statusi"><span class="badge ${m.statusi}">${m.statusi}</span></td>
    <td class="act"><button class="link" data-in="${m.id}">Hyrje</button>
        <button class="link" data-edit="${m.id}">Ndrysho</button>
        <button class="danger" data-del="${m.id}">Fshi</button></td></tr>`).join('')
    : '<tr><td colspan="7" class="empty">Nuk u gjet asnjë anëtar.</td></tr>';
});
$('#search').oninput = loadMembers;
$('#membersBody').onclick = guard(async e => {
  const {edit, del, in: hyrje} = e.target.dataset;
  if (edit) openMember(members.find(m => m.id == edit));
  if (hyrje) { const r = await api('checkins', {method: 'POST', body: {anetar_id: hyrje}}); toast(`Hyrja e ${r.emri} u regjistrua`); }
  if (del && confirm('Të fshihet ky anëtar bashkë me pagesat dhe hyrjet e tij?')) {
    await api('members', {method: 'DELETE', params: `&id=${del}`}); toast('Anëtari u fshi'); loadMembers();
  }
});
const openMember = guard(async m => {
  const f = $('#memberForm'); f.reset();
  $('#memberTitle').textContent = m ? 'Ndrysho anëtarin' : 'Anëtar i ri';
  f.id.value = m?.id ?? '';
  ['emri','mbiemri','email','telefoni'].forEach(k => f[k].value = m?.[k] ?? '');
  const [plans, tr] = await Promise.all([api('plans'), api('trainers')]);
  $('#planSelect').innerHTML = plans.map(p => `<option value="${p.id}" ${p.id == m?.plan_id ? 'selected' : ''}>${esc(p.emri)} – ${p.cmimi} € (${p.ditet} ditë)</option>`).join('');
  $('#trainerSelect').innerHTML = '<option value="">Pa trajner</option>' +
    tr.map(t => `<option value="${t.id}" ${t.id == m?.trajner_id ? 'selected' : ''}>${esc(t.emri)} ${esc(t.mbiemri)}</option>`).join('');
  $('#memberDialog').showModal();
});
$('#addMember').onclick = () => openMember(null);
$('#memberForm').onsubmit = guard(async e => {
  const f = e.target, id = f.id.value;
  await api('members', {method: id ? 'PUT' : 'POST', body: Object.fromEntries(new FormData(f)), params: id ? `&id=${id}` : ''});
  toast(id ? 'Ndryshimet u ruajtën' : 'Anëtari u shtua'); loadMembers();
});

// ---- Trajnerët ----
const loadTrainers = guard(async () => {
  trainers = await api('trainers');
  $('#trainersBody').innerHTML = trainers.length ? trainers.map(t => `
    <tr><td data-label="Trajneri"><b>${esc(t.emri)} ${esc(t.mbiemri)}</b></td><td data-label="Specialiteti">${esc(t.specialiteti)}</td><td data-label="Telefoni">${esc(t.telefoni)}</td>
    <td data-label="Anëtarë">${t.nr_anetaresh}</td>
    <td class="act"><button class="link" data-edit="${t.id}">Ndrysho</button><button class="danger" data-del="${t.id}">Fshi</button></td></tr>`).join('')
    : '<tr><td colspan="5" class="empty">Nuk ka trajnerë. Shto të parin.</td></tr>';
});
$('#trainersBody').onclick = guard(async e => {
  const {edit, del} = e.target.dataset;
  if (edit) openTrainer(trainers.find(t => t.id == edit));
  if (del && confirm('Të fshihet ky trajner? Anëtarët e tij mbeten pa trajner.')) {
    await api('trainers', {method: 'DELETE', params: `&id=${del}`}); toast('Trajneri u fshi'); loadTrainers();
  }
});
function openTrainer(t) {
  const f = $('#trainerForm'); f.reset();
  $('#trainerTitle').textContent = t ? 'Ndrysho trajnerin' : 'Trajner i ri';
  f.id.value = t?.id ?? '';
  ['emri','mbiemri','specialiteti','telefoni'].forEach(k => f[k].value = t?.[k] ?? '');
  $('#trainerDialog').showModal();
}
$('#addTrainer').onclick = () => openTrainer(null);
$('#trainerForm').onsubmit = guard(async e => {
  const f = e.target, id = f.id.value;
  await api('trainers', {method: id ? 'PUT' : 'POST', body: Object.fromEntries(new FormData(f)), params: id ? `&id=${id}` : ''});
  toast(id ? 'Ndryshimet u ruajtën' : 'Trajneri u shtua'); loadTrainers();
});

// ---- Hyrjet ----
const loadCheckins = guard(async () => {
  const rows = await api('checkins');
  $('#checkinsBody').innerHTML = rows.length
    ? rows.map(c => `<tr><td data-label="Koha">${fmtTime(c.koha)}</td><td data-label="Anëtari">${esc(c.anetari)}</td></tr>`).join('')
    : '<tr><td colspan="2" class="empty">Asnjë hyrje e regjistruar.</td></tr>';
});
async function fillMemberSelect(sel) {
  const list = await api('members');
  sel.innerHTML = list.map(m => `<option value="${m.id}">${esc(m.emri)} ${esc(m.mbiemri)} (${m.statusi})</option>`).join('');
}
$('#addCheckin').onclick = guard(async () => { await fillMemberSelect($('#checkinSelect')); $('#checkinDialog').showModal(); });
$('#checkinForm').onsubmit = guard(async e => {
  await api('checkins', {method: 'POST', body: Object.fromEntries(new FormData(e.target))});
  toast('Hyrja u regjistrua'); loadCheckins();
});

// ---- Pagesat ----
const loadPayments = guard(async () => {
  const rows = await api('payments');
  $('#paymentsBody').innerHTML = rows.length ? rows.map(p => `
    <tr><td data-label="Data">${fmtDate(p.data_pageses)}</td><td data-label="Anëtari">${esc(p.anetari)}</td><td data-label="Shuma">${Number(p.shuma).toFixed(2)} €</td><td data-label="Metoda">${esc(p.metoda)}</td></tr>`).join('')
    : '<tr><td colspan="4" class="empty">Nuk ka pagesa të regjistruara.</td></tr>';
});
$('#addPayment').onclick = guard(async () => { await fillMemberSelect($('#paySelect')); $('#paymentDialog').showModal(); });
$('#paymentForm').onsubmit = guard(async e => {
  await api('payments', {method: 'POST', body: Object.fromEntries(new FormData(e.target))});
  toast('Pagesa u regjistrua, anëtarësimi u zgjat'); loadPayments();
});

function refresh() {
  const tab = document.querySelector('.tab.active').dataset.tab;
  ({dashboard: loadStats, members: loadMembers, trainers: loadTrainers, checkins: loadCheckins, payments: loadPayments})[tab]();
}

// Fillimi: kontrollo nëse admini është kyçur
api('auth').then(r => showApp(r.admin)).catch(showLogin);
