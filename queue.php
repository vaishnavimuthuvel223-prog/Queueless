<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = require_role(['staff', 'admin']); page_header('Queue'); ?>
<div class="d-flex justify-content-between align-items-center mb-3"><h4 class="mb-0">Active queue <small class="text-muted fs-6">(online + counter, one token line)</small></h4>
 <a class="btn btn-teal" href="counter_order.php">+ Counter order</a></div>
<div id="low"></div><div id="err"></div>
<div class="ql-card card"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Token</th><th>Type</th><th>Items</th><th>Total</th><th>Status</th><th>Pickup by</th><th></th></tr></thead><tbody id="rows"></tbody></table></div></div>
<script>
const nxt = {pending:[['accepted','Accept'],['cancelled','Cancel']], accepted:[['preparing','Start'],['cancelled','Cancel']], preparing:[['ready','Ready'],['delayed','Delay']], delayed:[['preparing','Resume'],['ready','Ready']], ready:[['collected','Collected']]};
async function setS(id, s) { const r = await api('../api/update_order_status.php', {order_id: id, new_status: s}); if (!r.ok) document.getElementById('err').innerHTML = `<div class="alert alert-danger">${esc(r.error)}</div>`; load(); }
async function load() { const r = await api('../api/queue_status.php?detail=1'); if (!r.ok) return;
 document.getElementById('low').innerHTML = r.low_stock.length ? `<div class="alert alert-warning py-2">Low stock: ${r.low_stock.map(i => esc(i.name) + ' (' + i.stock_quantity + ')').join(', ')}</div>` : '';
 document.getElementById('rows').innerHTML = r.orders.map(o => `<tr class="${o.overdue ? 'table-danger' : ''}"><td class="fw-bold">#${o.token_number}</td><td>${o.order_type}</td><td class="small">${esc(o.items)}</td>
  <td>${rupee(o.total_amount)}<div class="small text-muted">${o.payment_status}</div></td><td><span class="badge text-bg-secondary">${o.order_status}</span></td>
  <td>${o.pickup_deadline ? o.pickup_deadline.slice(11,16) : ''}${o.overdue ? ' <span class="badge text-bg-danger">OVERDUE</span>' : ''}</td>
  <td>${(nxt[o.order_status] || []).map(([s,l]) => `<button class="btn btn-sm ${s==='cancelled'?'btn-outline-danger':'btn-outline-primary'} me-1" onclick="setS(${o.id},'${s}')">${l}</button>`).join('')}${o.can_mark_missed ? `<button class="btn btn-sm btn-outline-danger" onclick="setS(${o.id},'missed')">Mark missed</button>` : ''}</td></tr>`).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">Queue is empty.</td></tr>'; }
load(); setInterval(load, 3000);
</script>
<?php require __DIR__ . '/../includes/footer.php';
