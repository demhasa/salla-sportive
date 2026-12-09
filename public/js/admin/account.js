import { $, html, render, handleForm, passwordField, setCsrf, toast } from '../core.js';
import { admin } from './shared.js';

export async function account(view) {
  render(view, html`<div class="head"><div><h1>Llogaria ime</h1></div></div>
    <div class="settings"><form class="card pad" novalidate><h2>Ndrysho fjalëkalimin</h2>
      ${passwordField('current_password', 'Fjalëkalimi aktual', { complete: 'current-password' })}
      ${passwordField('new_password', 'Fjalëkalimi i ri', { hint: 'Të paktën 8 karaktere. Pajisjet e tjera dalin nga llogaria.' })}
      ${passwordField('new_password_confirm', 'Përsërit fjalëkalimin e ri')}
      <button class="btn primary">Ndrysho fjalëkalimin</button></form></div>`);
  handleForm($('form', view), async (values, form) => {
    setCsrf((await admin('password', { method: 'POST', body: values })).csrf);
    form.reset();
    toast('Fjalëkalimi u ndryshua.');
  });
}
