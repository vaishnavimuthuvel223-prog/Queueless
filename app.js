const CSRF = document.querySelector('meta[name=csrf]')?.content || '';
async function api(url, body) {
  const r = await fetch(url, {method: body ? 'POST' : 'GET', credentials: 'same-origin',
    headers: body ? {'Content-Type': 'application/json', 'X-CSRF-Token': CSRF} : {},
    body: body ? JSON.stringify(body) : undefined});
  let j = {}; try { j = await r.json(); } catch (e) { j = {ok: false, error: 'Server error'}; }
  return j;
}
const rupee = n => '₹' + Number(n).toFixed(2);
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
