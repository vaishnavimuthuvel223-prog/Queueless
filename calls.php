<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';
$manualItems = menu_with_offers(true);
page_header('Token call control'); ?>
<style>
.call-page{max-width:1440px;margin:auto}.call-hero{display:flex;justify-content:space-between;align-items:center;gap:20px;background:linear-gradient(120deg,#431407,#c2410c 62%,#f97316);color:#fff;padding:clamp(22px,4vw,42px);border-radius:26px;box-shadow:0 18px 50px #7c2d1229}.call-hero h1{font-weight:850;letter-spacing:-.04em}.call-hero p{color:#ffedd5;margin-bottom:0}.call-hero .hero-kicker{color:#fed7aa}.call-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(310px,390px);gap:20px;align-items:start}.call-card,.call-side{background:#fff;border:1px solid #f0e5db;border-radius:22px;box-shadow:0 8px 26px #4314070c}.ready-row{display:grid;grid-template-columns:68px minmax(0,1fr) auto;align-items:center;gap:14px;padding:15px;border:1px solid #f3e7dc;border-radius:17px;animation:callIn .3s ease both}.ready-token{width:68px;height:68px;display:grid;place-items:center;border-radius:19px;background:linear-gradient(145deg,#bbf7d0,#4ade80);color:#14532d;font-size:1.45rem;font-weight:900}.ready-info{min-width:0}.ready-info strong{color:#31190e}.order-lines{display:grid;gap:3px;margin:5px 0}.order-line{display:flex;justify-content:space-between;gap:8px;font-size:.83rem;color:#65574b}.order-total{display:flex;gap:10px;flex-wrap:wrap;align-items:center;font-size:.9rem;font-weight:850;color:#431407}.payment-tag{display:inline-flex;align-items:center;gap:4px;border-radius:99px;padding:3px 8px;background:#fff1e6;color:#9a3412;font-size:.72rem;font-weight:750}.call-btn{border:0;border-radius:13px;padding:12px 15px;background:#ea580c;color:#fff;font-weight:800;white-space:nowrap;box-shadow:0 6px 18px #ea580c35}.call-btn:hover{background:#c2410c}.call-btn:disabled{opacity:.62}.call-btn.called{background:#496b54}.call-side{padding:20px;background:linear-gradient(180deg,#fff,#fff7ed)}.call-side h2{font-size:1.05rem;font-weight:850;color:#431407}.call-hint{padding:12px;border-radius:13px;background:#fff1e6;color:#7c2d12;font-size:.82rem}.call-live{display:inline-flex;align-items:center;gap:7px;color:#177245;font-size:.82rem;font-weight:750}.call-live:before{content:"";width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 10px #22c55e;animation:livePulse 1.4s infinite}.manual-menu{display:grid;gap:8px;max-height:340px;overflow:auto;margin:12px 0}.manual-item{display:grid;grid-template-columns:1fr 86px;gap:10px;align-items:center;padding:9px 10px;border:1px solid #f1e5db;border-radius:13px;background:#fff}.manual-item strong{display:block;font-size:.88rem;color:#31190e}.manual-item small{color:#85796f}.manual-item input{min-height:40px;text-align:center;border-radius:10px}.manual-total{display:flex;justify-content:space-between;align-items:center;border-top:1px solid #f1e5db;padding-top:12px;font-weight:800}.paper-submit{border:0;border-radius:13px;background:linear-gradient(100deg,#c2410c,#f97316);color:white;font-weight:800;padding:12px}.payment-choice{display:flex;gap:8px}.payment-choice label{flex:1;border:1px solid #f1e5db;padding:9px;border-radius:12px;font-size:.82rem;font-weight:700}.payment-choice input{accent-color:#ea580c;margin-right:4px}@keyframes callIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}@keyframes livePulse{50%{opacity:.35}}@media(max-width:880px){.call-layout{grid-template-columns:1fr}.call-side{order:2}}@media(max-width:600px){.call-hero{align-items:flex-start;flex-direction:column}.call-hero .btn{width:100%}.ready-row{grid-template-columns:54px minmax(0,1fr);gap:11px;padding:12px}.ready-token{width:54px;height:54px;border-radius:15px;font-size:1.15rem}.ready-row>.call-btn{grid-column:1/-1;width:100%}.manual-menu{max-height:unset}}
.paper-ticket{max-width:360px;margin:20px auto;padding:20px;border:1px dashed #72513b;background:#fff;color:#1c1712;font-family:monospace}.paper-ticket h2,.paper-ticket h3{text-align:center}.paper-ticket .ticket-line{display:flex;justify-content:space-between;gap:12px}.paper-ticket .ticket-total{border-top:1px dashed #72513b;margin-top:10px;padding-top:10px;font-size:1.1rem;font-weight:800}
@media print{body *{visibility:hidden!important}#paperTicket,#paperTicket *{visibility:visible!important}#paperTicket{display:block!important;position:absolute;left:0;top:0;width:72mm;margin:0;padding:8mm;border:0}}
</style>
<div class="call-page">
<section class="call-hero mb-4"><div><span class="hero-kicker">LIVE TOKEN CONTROL</span><h1 class="mt-2 mb-2">Token & paper-order desk</h1><p>Review food, quantity, total and payment mode. Call a ready token to announce it on the live display.</p></div><a class="btn btn-light btn-lg fw-bold" href="../display/" target="_blank" rel="noopener"><i class="bi bi-display me-2"></i>Open TV display</a></section>
<div id="callMessage" aria-live="polite"></div>
<section id="paperTicket" class="paper-ticket" hidden></section>
<div class="call-layout">
 <section class="call-card p-3 p-md-4 mb-3" style="grid-column:1/-1"><div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="mb-1">New and preparing orders</h2><div class="small text-muted">New student orders appear here immediately; bills are available while the kitchen prepares them.</div></div><span class="badge text-bg-warning" id="activeOrderCount">0 active</span></div><div id="activeOrders" class="d-grid gap-2"><div class="text-center text-muted py-3">Loading active orders…</div></div></section>
 <section class="call-card p-3 p-md-4"><div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="mb-1">Ready for collection</h2><div class="small text-muted">Newest ready tokens appear first; each token can be called again if needed.</div></div><span class="call-live"><span id="connection">Live</span></span></div>
 <div id="readyOrders" class="d-grid gap-2"><div class="text-center text-muted py-5"><i class="bi bi-arrow-repeat fs-1 d-block mb-2"></i>Loading ready tokens…</div></div></section>
 <aside class="call-side">
  <h2><i class="bi bi-ticket-perforated-fill text-warning me-2"></i>Create a paper token</h2>
  <p class="text-muted small">Select food and quantity. The server calculates the menu total, updates stock and puts the token on the live display.</p>
  <form id="paperTokenForm">
   <div class="manual-menu"><?php foreach ($manualItems as $item): ?>
    <label class="manual-item"><span><strong><?= e($item['name']) ?></strong><small>₹<?= number_format((float)$item['price'], 2) ?> · <?= (int)$item['stock_quantity'] ?> available</small></span><input class="form-control paper-qty" type="number" min="0" max="<?= min(20, (int)$item['stock_quantity']) ?>" value="0" inputmode="numeric" aria-label="<?= e($item['name']) ?> quantity" data-id="<?= (int)$item['id'] ?>" data-price="<?= e($item['price']) ?>"></label>
   <?php endforeach; ?></div>
   <div class="payment-choice mb-2"><label><input type="radio" name="payment_method" value="cash" checked> Offline · Cash</label><label><input type="radio" name="payment_method" value="demo"> Online · Demo</label></div>
   <div class="small text-muted mb-2">Online gateway payments are not integrated; Demo records a clearly marked test payment only.</div>
   <div class="manual-total mb-3"><span>Estimated total</span><strong id="paperTotal">₹0.00</strong></div>
   <button class="paper-submit w-100" type="submit"><i class="bi bi-printer-fill me-1"></i>Create paper token</button>
  </form>
  <hr><h2><i class="bi bi-broadcast-pin text-warning me-2"></i>Display sync</h2><p class="text-muted small">Keep the TV display open. Before calling, click <strong>Enable voice</strong> on the TV once; each new admin call will then be spoken twice automatically.</p>
  <a class="btn btn-dark w-100" href="../display/" target="_blank" rel="noopener">Open display in another tab</a>
 </aside>
</div>
</div>
<script>
const readyContainer=document.getElementById('readyOrders'),activeContainer=document.getElementById('activeOrders'),callMessage=document.getElementById('callMessage');
let lastReadySignature='';
const money=value=>'₹'+Number(value).toFixed(2);
function renderActiveOrders(orders){
 document.getElementById('activeOrderCount').textContent=`${orders.length} active`;
 if(!orders.length){activeContainer.innerHTML='<div class="text-center text-muted py-3">No new or preparing orders.</div>';return;}
 activeContainer.innerHTML=orders.map(order=>`<article class="ready-row"><div class="ready-token">#${Number(order.token_number)}</div><div class="ready-info"><strong>Token #${Number(order.token_number)} · ${esc(order.order_status)}</strong><div class="order-lines">${esc(order.items||'')}</div><div class="order-total"><span>Total ${money(order.total_amount)}</span><span class="payment-tag">${esc(order.payment_status)}</span></div><a class="btn btn-sm btn-outline-secondary mt-2" href="bill.php?id=${Number(order.id)}" target="_blank" rel="noopener"><i class="bi bi-receipt me-1"></i>Digital bill</a></div></article>`).join('');
}
async function announce(orderId,button){
 button.disabled=true;const original=button.innerHTML;button.innerHTML='<span class="spinner-border spinner-border-sm me-1"></span>Calling';
 try{
  const result=await api('../api/announce_token.php',{order_id:orderId});
  if(!result.ok){callMessage.innerHTML=`<div class="alert alert-danger">${esc(result.error||'Unable to send the call.')}</div>`;button.disabled=false;button.innerHTML=original;return;}
  callMessage.innerHTML=`<div class="alert alert-success">Token #${Number(result.token)} called on the display. It will be announced twice.</div>`;
  button.disabled=false;button.classList.add('called');button.innerHTML='<i class="bi bi-megaphone-fill me-1"></i>Call again';
  await refreshReady();
 }catch(error){
  callMessage.innerHTML='<div class="alert alert-danger">The call could not reach the server. Check the connection and try again.</div>';
  button.disabled=false;button.innerHTML=original;
 }
}
async function markNotReceived(orderId,token,button){
 if(!window.confirm(`Mark token #${token} as not received? It will move to Not collected on the TV display.`))return;
 button.disabled=true;const original=button.innerHTML;button.innerHTML='<span class="spinner-border spinner-border-sm me-1"></span>Updating';
 try{
  const result=await api('../api/mark_not_received.php',{order_id:orderId});
  if(!result.ok){callMessage.innerHTML=`<div class="alert alert-danger">${esc(result.error||'Could not update this token.')}</div>`;button.disabled=false;button.innerHTML=original;return;}
  callMessage.innerHTML=`<div class="alert alert-warning">${esc(result.message)}</div>`;
  await refreshReady();
 }catch(error){
  callMessage.innerHTML='<div class="alert alert-danger">Could not update the token. Check the connection and try again.</div>';
  button.disabled=false;button.innerHTML=original;
 }
}
function renderOrders(orders){
 if(!orders.length){readyContainer.innerHTML='<div class="text-center text-muted py-5"><i class="bi bi-bag-check fs-1 d-block mb-2"></i>No ready tokens at the moment.</div>';return;}
 readyContainer.innerHTML=orders.map(order=>{
  const lines=order.items.map(item=>`<div class="order-line"><span>${Number(item.quantity)} × ${esc(item.name)} <span class="text-muted">(${money(item.unit_price)} each)</span></span><strong>${money(item.line_total)}</strong></div>`).join('');
  const called=Boolean(order.last_called_at);
  return `<article class="ready-row" data-order="${Number(order.id)}"><div class="ready-token">#${Number(order.token_number)}</div><div class="ready-info"><strong>Token #${Number(order.token_number)}</strong><div class="order-lines">${lines}</div><div class="order-total"><span>Total ${money(order.total_amount)}</span><span class="payment-tag">${esc(order.payment_mode)} · ${esc(order.payment_label)}</span></div><a class="btn btn-sm btn-outline-secondary mt-2" href="bill.php?id=${Number(order.id)}" target="_blank" rel="noopener"><i class="bi bi-receipt me-1"></i>Digital bill</a></div><div class="d-grid gap-2"><button class="call-btn${called?' called':''}" type="button" data-announce="${Number(order.id)}"><i class="bi bi-megaphone-fill me-1"></i>${called?'Call again':'Call token'}</button><button class="btn btn-sm btn-outline-danger" type="button" data-not-received="${Number(order.id)}" data-token="${Number(order.token_number)}"><i class="bi bi-person-x me-1"></i>Not received</button></div></article>`;
 }).join('');
 readyContainer.querySelectorAll('[data-announce]').forEach(button=>button.onclick=()=>announce(Number(button.dataset.announce),button));
 readyContainer.querySelectorAll('[data-not-received]').forEach(button=>button.onclick=()=>markNotReceived(Number(button.dataset.notReceived),Number(button.dataset.token),button));
}
async function refreshReady(){
 try{
  const result=await api('../api/ready_tokens.php');
  if(!result.ok)throw new Error(result.error||'Ready-token list unavailable');
  document.getElementById('connection').textContent='Live';
  renderActiveOrders(result.active_orders||[]);
  const signature=JSON.stringify(result.orders);
  if(signature!==lastReadySignature){lastReadySignature=signature;renderOrders(result.orders);}
 }catch(error){document.getElementById('connection').textContent='Reconnecting';}
}
const qtyInputs=[...document.querySelectorAll('.paper-qty')];
function updatePaperTotal(){
 const total=qtyInputs.reduce((sum,input)=>sum+Number(input.value||0)*Number(input.dataset.price),0);
 document.getElementById('paperTotal').textContent=money(total);
}
qtyInputs.forEach(input=>input.addEventListener('input',updatePaperTotal));
document.getElementById('paperTokenForm').addEventListener('submit',async event=>{
 event.preventDefault();
 const submit=event.currentTarget.querySelector('button[type=submit]');
 submit.disabled=true;submit.innerHTML='<span class="spinner-border spinner-border-sm me-1"></span>Creating paper token';
 const items=qtyInputs.map(input=>({id:Number(input.dataset.id),qty:Number(input.value||0)})).filter(item=>item.qty>0);
 const payment_method=document.querySelector('input[name=payment_method]:checked').value;
 try{
  const result=await api('../api/manual_paper_token.php',{items,payment_method});
  if(!result.ok){callMessage.innerHTML=`<div class="alert alert-danger">${esc(result.error||'Could not create token.')}</div>`;return;}
  const ticket=document.getElementById('paperTicket');
  ticket.innerHTML=`<h2>QUEUELESS CANTEEN</h2><h3>PAPER TOKEN #${Number(result.token)}</h3><hr>${result.items.map(item=>`<div class="ticket-line"><span>${Number(item.quantity)} × ${esc(item.name)}</span><span>${money(item.line_total)}</span></div>`).join('')}<div class="ticket-line ticket-total"><span>TOTAL</span><span>${money(result.total)}</span></div><p class="text-center mt-2 mb-0">${esc(result.payment_mode)}</p>`;
  ticket.hidden=false;
  callMessage.innerHTML=`<div class="alert alert-success d-flex flex-wrap align-items-center gap-2"><span><strong>Paper token #${Number(result.token)} created.</strong> Total ${money(result.total)} · ${esc(result.payment_mode)}. Added to the live display; call it when ready to collect.</span><a class="btn btn-sm btn-outline-dark ms-auto" href="bill.php?id=${Number(result.order_id)}" target="_blank" rel="noopener"><i class="bi bi-receipt me-1"></i>Digital bill</a><button class="btn btn-sm btn-dark" id="printPaperTicket" type="button"><i class="bi bi-printer-fill me-1"></i>Print token</button></div>`;
  document.getElementById('printPaperTicket').onclick=()=>window.print();
  qtyInputs.forEach(input=>input.value='0');updatePaperTotal();await refreshReady();
 }catch(error){callMessage.innerHTML='<div class="alert alert-danger">Could not create the paper token. Check the connection and try again.</div>';}
 finally{submit.disabled=false;submit.innerHTML='<i class="bi bi-printer-fill me-1"></i>Create paper token';}
});
refreshReady();setInterval(refreshReady,3000);
</script>
<?php require __DIR__ . '/../includes/footer.php';
