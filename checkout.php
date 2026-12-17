<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';
$u = public_student();
$uid = (int)$u['id'];
$preorder = ($_GET['mode'] ?? 'onsite') === 'preorder';
$cfg = settings();
$pdo = db();
$policyQuery = $pdo->prepare('SELECT * FROM policy_versions WHERE policy_key = ? AND is_active = 1');
$policyQuery->execute([$cfg['required_policy_key']]);
$policy = $policyQuery->fetch();
$alreadyPreordered = false;
$slots = [];
$hasOpenSlot = false;
if ($preorder) {
    $preordersEnabled = !empty($cfg['preorders_enabled']);
    $daily = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND ordering_channel = 'preorder' AND created_at >= ? AND created_at < ?");
    $daily->execute([$uid, local_today() . ' 00:00:00', date('Y-m-d H:i:s', strtotime(local_today() . ' +1 day'))]);
    $alreadyPreordered = (int)$daily->fetchColumn() > 0;
    $slotQuery = $pdo->prepare("SELECT ps.*,
        (SELECT COUNT(*) FROM orders o WHERE o.pickup_slot_id = ps.id AND o.ordering_channel = 'preorder'
            AND o.order_status NOT IN ('cancelled','missed')) booked
        FROM pickup_slots ps WHERE ps.slot_date >= ? AND ps.is_active = 1
            AND (ps.slot_date > ? OR ps.end_time > ?)
        ORDER BY ps.slot_date, ps.start_time LIMIT 2");
    $slotQuery->execute([local_today(), local_today(), date('H:i:s')]);
    $slots = $slotQuery->fetchAll();
    if (!$preordersEnabled) $slots = [];
} else {
    $challenge = $pdo->prepare("SELECT verified_at FROM otp_challenges WHERE challenge_id = ? AND user_id = ?
        AND ordering_session_hash = ? AND verification_status = 'verified' AND used_at IS NULL");
    $challenge->execute([$_SESSION['otp_challenge_id'] ?? '', $uid, hash('sha256', session_id())]);
    $verifiedAt = $challenge->fetchColumn();
    if (!$verifiedAt || strtotime($verifiedAt) + 60 * (int)$cfg['onsite_verification_valid_minutes'] < time()) {
        header('Location: verify_presence.php'); exit;
    }
}
page_header($preorder ? 'Preorder checkout' : 'On-campus order checkout'); ?>
<style>
.checkout-hero{padding:22px;border-radius:20px;background:linear-gradient(115deg,#431407,#c2410c 60%,#f97316);color:white}.checkout-hero p{color:#ffedd5}.checkout-card{border-radius:19px;border:1px solid #f0e5db}.checkout-fee{color:#9a3412;font-weight:800}
</style>
<section class="checkout-hero mb-4"><span class="small fw-bold text-uppercase"><?= $preorder ? 'Order from anywhere' : 'On-campus OTP order' ?></span><h1 class="h3 mt-2 mb-1"><?= $preorder ? 'Reserve your pickup slot' : 'Complete your canteen order' ?></h1><p class="mb-0"><?= $preorder ? 'No QR scan needed. Choose an admin-opened slot, accept the refund policy and pay online.' : 'This order requires a fresh canteen OTP/QR scan. On-campus orders have no daily limit and no preorder service fee.' ?></p></section>
<div id="alert"></div>
<?php if ($preorder && $alreadyPreordered): ?><div class="alert alert-warning">You have already placed your one preorder for today. On-campus OTP orders remain available without a daily limit.</div><?php endif; ?>
<?php if ($preorder && !$policy): ?><div class="alert alert-danger">The canteen has not published an active refund policy. Preorders are paused; please contact the canteen.</div><?php endif; ?>
<?php if ($preorder && empty($cfg['preorders_enabled'])): ?><div class="alert alert-warning">Preorders are currently closed by the canteen. Please check again later; on-campus OTP ordering is separate.</div><?php endif; ?>
<div class="row g-3"><div class="col-lg-7">
<section class="ql-card card checkout-card p-3 p-md-4 mb-3"><h2 class="h5">Your food</h2><div id="lines" class="small"></div><hr><div class="d-flex justify-content-between"><span>Food subtotal</span><strong id="foodTotal"></strong></div>
<?php if ($preorder): ?><div class="d-flex justify-content-between mt-2"><span>Preorder service fee</span><strong class="checkout-fee">+₹10.00</strong></div><?php endif; ?><div class="d-flex justify-content-between border-top pt-2 mt-2"><strong>Estimated amount</strong><strong id="est"></strong></div><div class="small text-muted mt-2">Menu prices and offers are recalculated on the server before the order is saved.</div></section>
<?php if ($preorder): ?><section class="ql-card card checkout-card p-3 p-md-4"><h2 class="h5">Available pickup slots</h2>
<?php if (!$slots): ?><div class="text-danger"><?= empty($cfg['preorders_enabled']) ? 'Preorders are closed right now.' : 'No preorder slots are available. The admin must enable a slot before you can place a preorder.' ?></div><?php else: ?><select id="slot" class="form-select"><?php $hasOpenSlot = false; foreach ($slots as $slot): $left = (int)$slot['max_capacity'] - (int)$slot['booked']; $full = $left <= 0; if (!$full) $hasOpenSlot = true; ?>
<option value="<?= (int)$slot['id'] ?>" <?= $full ? 'disabled' : '' ?>><?= e($slot['slot_name']) ?> · <?= e(date('D, M j', strtotime($slot['slot_date']))) ?> · <?= e(date('g:i A', strtotime($slot['start_time']))) ?>–<?= e(date('g:i A', strtotime($slot['end_time']))) ?> · <?= $full ? 'Full' : "$left places left" ?></option><?php endforeach; ?></select><?php if (!$hasOpenSlot): ?><div class="small text-danger mt-2">All active slots are full.</div><?php endif; ?><?php endif; ?>
</section><?php endif; ?></div>
<div class="col-lg-5">
<section class="ql-card card checkout-card p-3 p-md-4 mb-3"><h2 class="h5">Payment</h2><span class="badge text-bg-warning align-self-start">Online demo payment</span><p class="small text-muted mt-2 mb-0">This prototype does not connect to a payment gateway and will not charge real money. The preorder fee is recorded with the demo payment.</p></section>
<?php if ($policy): ?><section class="ql-card card checkout-card p-3 p-md-4 mb-3"><h2 class="h6"><?= e($policy['policy_name']) ?> v<?= e($policy['version_number']) ?></h2><pre class="small mb-3" style="white-space:pre-wrap;max-height:200px;overflow:auto"><?= e($policy['policy_text']) ?></pre><label class="form-check"><input type="checkbox" id="acc" class="form-check-input"><span class="form-check-label small">I have read and accept the refund and missed-pickup policy for this order.</span></label></section><?php endif; ?>
<button id="place" class="btn btn-teal btn-lg w-100" <?= ($preorder && ($alreadyPreordered || !$hasOpenSlot || !$policy)) ? 'disabled' : '' ?>><?= $preorder ? 'Accept policy & place preorder' : 'Place OTP-verified order' ?></button>
<?php if ($preorder): ?><p class="small text-muted mt-2">One preorder per student each local day. Each pickup slot has a canteen-managed capacity (50 by default).</p><?php endif; ?>
</div></div>
<script src="<?= BASE_URL ?>/assets/js/cart.js"></script>
<script>
const cart=Cart.get(),isPreorder=<?= $preorder ? 'true' : 'false' ?>,fee=isPreorder?10:0;
document.getElementById('lines').innerHTML=Object.values(cart).map(item=>`<div class="d-flex justify-content-between py-1"><span>${esc(item.name)} × ${Number(item.qty)}</span><span>${rupee(Number(item.qty)*Number(item.price))}</span></div>`).join('')||'Cart is empty. <a href="menu.php">Back to menu</a>';
const subtotal=Cart.total();document.getElementById('foodTotal').textContent=rupee(subtotal);document.getElementById('est').textContent=rupee(subtotal+fee);
document.getElementById('place').onclick=async function(){
 const button=this,policyBox=document.getElementById('acc');
 if(!Cart.items().length){document.getElementById('alert').innerHTML='<div class="alert alert-warning">Your cart is empty. Add menu items before checkout.</div>';return;}
 if(policyBox&&!policyBox.checked){document.getElementById('alert').innerHTML='<div class="alert alert-warning">Please accept the refund and missed-pickup policy to continue.</div>';return;}
 button.disabled=true;
 const payload={items:Cart.items(),order_mode:isPreorder?'preorder':'onsite',accept_policy:policyBox?policyBox.checked:false};
 if(isPreorder)payload.pickup_slot_id=Number(document.getElementById('slot')?.value||0);
 try{
  const result=await api('../api/create_order.php',payload);
  if(result.ok){Cart.clear();location.href='my_orders.php?new='+Number(result.token)+'&order='+Number(result.order_id);return;}
  document.getElementById('alert').innerHTML=`<div class="alert alert-danger">${esc(result.error||'Could not place the order.')}</div>`;
 }catch(error){document.getElementById('alert').innerHTML='<div class="alert alert-danger">The order service could not be reached. Please retry.</div>';}
 button.disabled=false;
};
</script>
<?php require __DIR__ . '/../includes/footer.php';
