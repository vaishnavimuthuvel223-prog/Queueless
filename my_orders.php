<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = public_student(); page_header('My orders'); ?>
<?php if (!empty($_GET['new'])): ?><div class="alert alert-success d-flex flex-wrap align-items-center gap-2">Order placed! Your token is <strong>#<?= (int)$_GET['new'] ?></strong>.<a class="btn btn-sm btn-success ms-auto" href="bill.php?id=<?= (int)($_GET['order'] ?? 0) ?>"><i class="bi bi-receipt me-1"></i>Open digital bill</a></div><?php endif; ?>
<h4>My orders <small class="text-muted fs-6">(live)</small></h4><div id="list" class="row g-3"><div class="text-muted">Loading…</div></div>
<script>
const badge = {pending:'secondary',accepted:'info',preparing:'warning',ready:'success',collected:'dark',delayed:'danger',missed:'danger',cancelled:'secondary'};
async function load() { const r = await api('../api/order_status.php'); if (!r.ok) return;
  document.getElementById('list').innerHTML = r.orders.map(o => `<div class="col-md-6"><div class="ql-card card p-3">
   <div class="d-flex justify-content-between"><span class="token-big">#${o.token_number}</span><span class="badge text-bg-${badge[o.order_status]} align-self-start">${o.order_status}</span></div>
   ${o.ordering_channel === 'preorder' ? '<span class="badge text-bg-warning mb-1">Preorder · +₹10 fee</span>' : '<span class="badge text-bg-light mb-1">OTP order</span>'}
   <div class="small">${esc(o.items || '')}</div><div class="small text-muted">${rupee(o.total_amount)} · payment: ${esc(o.payment_status)}${o.payment_status === 'demo_paid' ? ' (demo)' : ''}</div>
   ${['pending','accepted','preparing','delayed'].includes(o.order_status) ? `<div class="small mt-1">${o.ahead} order(s) ahead · est. ~${o.est_wait_minutes} min <span class="text-muted">(estimate, not a guarantee)</span></div>` : ''}
   ${o.order_status === 'ready' ? '<div class="alert alert-success py-1 mt-2 mb-0">Ready! Collect at the counter.</div>' : ''}
   ${o.pickup_deadline ? `<div class="small text-muted">Collect by ${o.pickup_deadline.slice(11,16)}</div>` : ''}
   <a class="btn btn-outline-light btn-sm mt-3" href="bill.php?id=${Number(o.id)}"><i class="bi bi-receipt me-1"></i>View digital bill</a></div></div>`).join('') || '<div class="text-muted">No orders yet.</div>'; }
load(); setInterval(load, 4000);
</script>
<?php require __DIR__ . '/../includes/footer.php';
