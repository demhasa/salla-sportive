import { $, html, render, icon, badge, fmtDate, skeleton, empty, guard, toast, formDialog, confirmDialog } from '../core.js';
import { admin, refresh } from './shared.js';

const contact = t => html`<div class="contact">${t.phone ? html`<span>${icon('phone')}${t.phone}</span>` : ''}${t.email ? html`<span>${icon('mail')}${t.email}</span>` : ''}</div>`;
const count = n => `${n} ${Number(n) === 1 ? 'anëtar' : 'anëtarë'}`;

export async function trainers(view, { signal }) {
  if (!$('.cards', view)) render(view, html`<div class="card">${skeleton()}</div>`);
  const list = await admin('trainers', { signal });
  render(view, html`<div class="head"><div><h1>Trajnerët</h1></div><button type="button" class="btn primary" data-add>${icon('plus')}Shto trajner</button></div>
    ${list.length === 0 ? html`<div class="card">${empty('dumbbell', 'Ende nuk ka trajnerë', 'Shto trajnerët që t’ua caktosh anëtarëve.')}</div>` : html`<div class="cards">${list.map(t => html`
      <article class="card tcard"><div><h2><a href="#trainer/${t.id}">${t.name}</a></h2><p class="muted">${t.specialization || 'Pa specializim'}</p></div>
        ${t.description ? html`<p class="desc">${t.description}</p>` : ''}${contact(t)}
        <footer><a href="#trainer/${t.id}">${count(t.members)}</a><span class="act-in">
          <button type="button" class="icon-btn" data-edit="${t.id}" aria-label="Ndrysho ${t.name}">${icon('edit')}</button>
          <button type="button" class="icon-btn danger" data-delete="${t.id}" aria-label="Fshi ${t.name}">${icon('trash')}</button></span></footer></article>`)}</div>`}`);
  view.addEventListener('click', e => {
    const b = e.target.closest('[data-add],[data-edit],[data-delete]');
    if (!b) return;
    const t = list.find(x => String(x.id) === (b.dataset.edit ?? b.dataset.delete));
    if (b.dataset.delete) deleteTrainer(t); else trainerDialog(t);
  }, { signal });
}

export async function trainer(view, { id, signal }) {
  render(view, html`<div class="card">${skeleton()}</div>`);
  const t = await admin('trainers', { query: { id }, signal });
  render(view, html`<a class="back" href="#trainers">${icon('back')}Trajnerët</a>
    <div class="head"><div><h1>${t.name}</h1><p>${t.specialization}</p></div>
      <button type="button" class="btn" id="edit">${icon('edit')}Ndrysho</button><button type="button" class="btn" id="delete">${icon('trash')}Fshi</button></div>
    <div class="profile"><section class="card pad"><dl class="facts"><div><dt>Telefoni</dt><dd>${t.phone || '–'}</dd></div><div><dt>Email</dt><dd>${t.email ?? '–'}</dd></div>
        <div><dt>Në ekip që nga</dt><dd>${fmtDate(t.created_at)}</dd></div></dl>${t.description ? html`<p class="muted" id="about">${t.description}</p>` : ''}</section>
      <section class="card"><div class="card-head"><h2>${count(t.members.length)}</h2></div>
        ${t.members.length === 0 ? empty('users', 'Asnjë anëtar', 'Cakto trajnerin kur shton ose ndryshon një anëtar.')
          : html`<ul class="list">${t.members.map(m => html`<li><div class="grow"><a class="name" href="#member/${m.id}">${m.name}</a><small>Skadon: ${fmtDate(m.end_date)}</small></div>${badge(m)}</li>`)}</ul>`}</section></div>`);
  $('#edit', view).onclick = () => trainerDialog(t);
  $('#delete', view).onclick = () => deleteTrainer({ ...t, members: t.members.length });
}

function trainerDialog(t = null) {
  formDialog({
    title: t ? 'Ndrysho trajnerin' : 'Shto trajner',
    submit: t ? 'Ruaj ndryshimet' : 'Shto trajnerin',
    body: html`
      <label class="field"><span>Emri dhe mbiemri</span><input name="name" maxlength="120" autocomplete="off" value="${t?.name}"></label>
      <label class="field"><span>Specializimi</span><input name="specialization" maxlength="120" autocomplete="off" placeholder="p.sh. Forcë dhe kondicion" value="${t?.specialization}"></label>
      <div class="row2"><label class="field"><span>Telefoni</span><input type="tel" name="phone" maxlength="30" autocomplete="off" value="${t?.phone}"></label>
        <label class="field"><span>Email</span><input type="email" name="email" maxlength="190" autocomplete="off" value="${t?.email}"></label></div>
      <label class="field"><span>Përshkrimi</span><textarea name="description" maxlength="1000">${t?.description}</textarea></label>`,
    send: async values => {
      await admin('trainers', { method: t ? 'PUT' : 'POST', query: t ? { id: t.id } : {}, body: values });
      toast(t ? 'Ndryshimet u ruajtën.' : 'Trajneri u shtua.');
      refresh();
    },
  });
}

const deleteTrainer = guard(async t => {
  const yes = await confirmDialog({
    title: `Të fshihet ${t.name}?`,
    text: Number(t.members) ? `${count(t.members)} mbeten pa trajner. Anëtarësimet e tyre nuk ndryshojnë.` : 'Ky trajner nuk ka anëtarë të caktuar.',
    action: 'Fshi trajnerin',
  });
  if (!yes) return;
  await admin('trainers', { method: 'DELETE', query: { id: t.id } });
  toast('Trajneri u fshi.');
  if (location.hash.startsWith('#trainer/')) location.hash = 'trainers'; else refresh();
});
