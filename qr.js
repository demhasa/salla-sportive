const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmtMin = m => m >= 60 ? `${Math.floor(m / 60)} o ${m % 60} min` : `${m} min`;
let expiresAt = 0, loading = false;

async function loadToken() {
  if (loading) return; loading = true;
  try {
    const res = await fetch('qr_api.php?resource=token');
    if (res.status === 401) { $('#need').hidden = false; $('#main').hidden = true; return; }
    const d = await res.json();
    $('#need').hidden = true; $('#main').hidden = false;
    $('#tok').textContent = d.token;
    if (window.qrcode) {
      const link = new URL('scanner.html#t=' + d.token, location.href).href;
      const qr = qrcode(0, 'M'); qr.addData(link); qr.make();
      $('#qr').innerHTML = qr.createImgTag(8, 2);
    } else $('#qr').textContent = 'Biblioteka e QR nuk u ngarkua. Përdor kodin tekst më poshtë.';
    expiresAt = Date.now() + d.expires_in * 1000;
  } catch (e) { $('#qr').textContent = 'Gabim lidhjeje. Provo përsëri.'; expiresAt = Date.now() + 5000; }
  finally { loading = false; }
}
setInterval(() => {
  if (!expiresAt) return;
  const left = Math.max(0, (expiresAt - Date.now()) / 1000);
  $('#fill').style.width = Math.min(100, left / 30 * 100) + '%';
  $('#sec').textContent = Math.ceil(left);
  if (left <= 2) loadToken();
}, 250);

function delta(a, b) {
  if (a === b) return '<span class="cap">njësoj si javën e kaluar</span>';
  return a > b ? `<span class="up">▲ ${a - b} më shumë se javën e kaluar</span>` : `<span class="down">▼ ${b - a} më pak se javën e kaluar</span>`;
}
async function loadStats() {
  try {
    const res = await fetch('qr_api.php?resource=stats');
    if (!res.ok) return;
    const s = await res.json();
    $('#msg').textContent = s.mesazhi;
    $('#src').textContent = s.burimi === 'ai' ? 'Trajneri AI' : 'Trajneri yt virtual';
    $('#stats').innerHTML = `
      <div class="stat"><b>${s.vizita_kjo}</b><span>Vizita këtë javë</span><br><small>${delta(s.vizita_kjo, s.vizita_kaluar)}</small></div>
      <div class="stat"><b>${fmtMin(s.minuta_kjo)}</b><span>Koha në sallë këtë javë</span><br><small>javën e kaluar: ${fmtMin(s.minuta_kaluar)}</small></div>
      <div class="stat"><b>${s.streak}</b><span>Ditë radhazi</span></div>
      <div class="stat"><b>${s.mesatarja_min === null ? '–' : fmtMin(s.mesatarja_min)}</b><span>Mesatarja për seancë</span></div>`;
  } catch (e) {}
}
loadToken(); loadStats(); setInterval(loadStats, 30000);
