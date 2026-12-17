<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = require_role(['staff', 'admin']); $items = menu_with_offers(true); page_header('Counter order'); ?>
<h4>Counter (walk-in) order</h4><p class="text-muted small">Uses the same token line as online orders. Does not use any student's online allowance.</p><div id="msg"></div>
<div class="row g-3"><div class="col-md-8"><div class="ql-card card p-3"><?php foreach ($items as $i): ?>
 <div class="d-flex align-items-center justify-content-between border-bottom py-2"><div><strong><?= e($i['name']) ?></strong> <span class="text-muted small">₹<?= number_format($i['unit_price_after_offer'], 2) ?> · stock <?= (int)$i['stock_quantity'] ?></span></div>
 <input type="number" min="0" max="<?= (int)min(20, $i['stock_quantity']) ?>" value="0" class="form-control form-control-sm w-auto qty" style="width:80px" data-id="<?= $i['id'] ?>"></div><?php endforeach; ?></div></div>
<div class="col-md-4"><div class="ql-card card p-3"><label class="form-label">Note (optional, e.g. customer label)</label><input id="notes" class="form-control mb-3" maxlength="200">
 <button id="go" class="btn btn-teal w-100">Create order & token</button><div class="small text-muted mt-2">Payment recorded as pending cash; marked paid when collected.</div></div></div></div>
<script>document.getElementById('go').onclick = async function () {
  const items = [...document.querySelectorAll('.qty')].map(i => ({id: +i.dataset.id, qty: +i.value})).filter(i => i.qty > 0);
  const r = await api('../api/create_order.php', {items, notes: document.getElementById('notes').value});
  document.getElementById('msg').innerHTML = `<div class="alert alert-${r.ok ? 'success' : 'danger'}">${esc(r.ok ? 'Token #' + r.token + ' created (total ' + rupee(r.total) + ')' : r.error)}</div>`;
  if (r.ok) setTimeout(() => location.reload(), 1500); };</script>
<?php require __DIR__ . '/../includes/footer.php';
