import { $, html, render, icon, money, skeleton, toast, formDialog } from '../core.js';
import { admin, refresh } from './shared.js';

export async function plans(view, { signal }) {
  if (!$('.price', view)) render(view, html`<div class="card">${skeleton()}</div>`);
  const list = await admin('plans', { signal });
  render(view, html`<div class="head"><div><h1>Planet</h1><p>Çmimi i ri vlen për pagesat e ardhshme. Pagesat e kaluara nuk ndryshojnë.</p></div></div>
    <div class="cards">${list.map(p => html`<article class="card tcard"><div><h2>${p.name}</h2><p class="muted">Zgjat anëtarësimin ${p.duration_months} muaj</p></div>
      <p class="price">${money(p.price)}</p>${p.description ? html`<p class="muted">${p.description}</p>` : ''}
      <footer><a href="#members?status=active">${p.active_members} aktivë</a><button type="button" class="btn small" data-id="${p.id}">${icon('edit')}Ndrysho</button></footer></article>`)}</div>`);
  view.addEventListener('click', e => {
    const p = list.find(x => String(x.id) === e.target.closest('[data-id]')?.dataset.id);
    if (p) planDialog(p);
  }, { signal });
}

function planDialog(p) {
  formDialog({
    title: `Ndrysho planin ${p.name}`,
    submit: 'Ruaj planin',
    body: html`<div class="row2"><label class="field"><span>Emri</span><input name="name" maxlength="80" value="${p.name}"></label>
        <label class="field"><span>Çmimi (€)</span><input name="price" inputmode="decimal" value="${p.price}"></label></div>
      <label class="field"><span>Përshkrimi</span><input name="description" maxlength="255" value="${p.description}"></label>`,
    send: async values => {
      await admin('plans', { method: 'PUT', query: { id: p.id }, body: values });
      toast('Plani u ruajt.');
      refresh();
    },
  });
}
