<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = public_student(); $items = menu_with_offers(); $open = canteen_open(); $cfg = settings(); $pdo = db();
$slotsQuery = $pdo->prepare("SELECT ps.id, ps.slot_name, ps.slot_date, ps.start_time, ps.end_time, ps.max_capacity,
    (SELECT COUNT(*) FROM orders o WHERE o.pickup_slot_id = ps.id AND o.ordering_channel = 'preorder' AND o.order_status NOT IN ('cancelled','missed')) booked
    FROM pickup_slots ps WHERE ps.slot_date >= ? AND ps.is_active = 1
    AND (ps.slot_date > ? OR ps.end_time > ?) ORDER BY ps.slot_date, ps.start_time LIMIT 2");
$slotsQuery->execute([local_today(), local_today(), date('H:i:s')]); $preorderSlots = $slotsQuery->fetchAll();
$preorderSlots = array_values(array_filter($preorderSlots, static fn(array $slot): bool => (int)$slot['booked'] < (int)$slot['max_capacity']));
$preorderQuery = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND ordering_channel = 'preorder' AND created_at >= ? AND created_at < ?");
$preorderQuery->execute([$u['id'], local_today() . ' 00:00:00', date('Y-m-d H:i:s', strtotime(local_today() . ' +1 day'))]); $preorderedToday = (int)$preorderQuery->fetchColumn() > 0;
$preorderAvailable = !empty($cfg['preorders_enabled']) && (bool)$preorderSlots && !$preorderedToday;
$canOtpOrder = $open;
$cats = array_values(array_unique(array_column($items, 'category')));
// Simple rule-based picks: popular today-ish (last 7 days), then offered items, in-stock only
$pop = db()->query("SELECT oi.menu_item_id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.created_at > NOW() - INTERVAL 7 DAY AND o.order_status <> 'cancelled' GROUP BY oi.menu_item_id ORDER BY SUM(oi.quantity) DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
$h = (int)date('G'); $slotCat = $h < 11 ? 'Breakfast' : ($h < 15 ? 'Meals' : 'Snacks');
$reco = [];
foreach ($items as $i) if ($i['orderable']) { $why = in_array($i['id'], $pop) ? 'Popular this week' : ($i['offer_title'] ? 'On offer' : ($i['category'] === $slotCat ? 'Good for this time of day' : null)); if ($why) $reco[] = [$i, $why]; }
$reco = array_slice($reco, 0, 4);
$foodEmoji = ['Idli'=>'🍚','Dosa'=>'🥞','Poori'=>'🥟','Vada'=>'🍩','Veg Meals'=>'🍛','Fried Rice'=>'🥘','Chicken Biryani'=>'🍗','Chicken Noodles'=>'🍜','Chicken Rice'=>'🍲','Sandwich'=>'🥪','Samosa'=>'🥟','Tea'=>'🍵','Coffee'=>'☕','Fresh Juice'=>'🧃'];
page_header('Menu'); ?>
<section class="rest-hero mb-4"><div class="floaters" aria-hidden="true"><span>🍛</span><span>🥘</span><span>☕</span><span>🥞</span><span>🍜</span><span>🍗</span><span>🧃</span><span>🥟</span></div>
 <div style="position:relative;z-index:1"><span class="hero-kicker"><i class="bi bi-fire me-1"></i>HOT FROM THE CANTEEN</span><h2>Good food, <em>less waiting.</em></h2><p class="mb-3">Pick your favourites or just say it — in English, Thanglish or தமிழ். Try “rendu dosa” or “இரண்டு இட்லி”.</p><div class="kitchen-chips mb-3"><span>🥘 Freshly made</span><span>🥞 Dosa station</span><span>🥄 Ready to collect</span></div><a class="btn btn-teal btn-lg" href="#menuTop"><i class="bi bi-grid-3x3-gap-fill me-1"></i>View full menu</a></div>
 <div class="hero-side"><div class="glass voice-box"><label class="small text-uppercase fw-semibold" style="color:var(--gold)" for="voiceLang"><i class="bi bi-translate me-1"></i>Voice language</label><select id="voiceLang" class="form-select" aria-label="Voice language"><option value="en-IN">English / Thanglish</option><option value="ta-IN">தமிழ்</option></select><button id="voice" class="btn mic-btn"><i class="bi bi-mic-fill"></i>Order by voice</button></div></div></section>
<div class="voice-ov idle" id="voiceOv" role="dialog" aria-modal="true" aria-label="Voice order"><div class="voice-card"><div class="orb"><i class="bi bi-mic-fill"></i></div><h3 id="voiceState">Tap the mic and speak</h3><div class="vwave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="transcript" id="transcript">…</div>
 <div class="small mb-2 opacity-75">You can say several items: “two idli and one coffee”</div>
 <div class="vchips" id="vchips"><button type="button">2 idli and 1 coffee</button><button type="button">rendu dosa</button><button type="button">இரண்டு இட்லி</button><button type="button">one chicken biryani</button></div>
 <div class="d-flex gap-2 mb-2"><input id="voiceText" class="form-control" placeholder="…or type your order here" autocomplete="off"><button class="btn btn-teal" id="voiceGo" type="button">Add</button></div>
 <div class="d-flex gap-2 justify-content-center"><button class="btn btn-light" id="voiceRetry" type="button"><i class="bi bi-arrow-repeat me-1"></i>Listen again</button><button class="btn btn-outline-light" id="voiceClose" type="button">Close</button></div></div></div>
<div class="hero-cards row g-3 mb-4">
  <div class="col-md-4"><div class="hero-card"><span class="ico"><i class="bi bi-geo-alt"></i></span><div><small>On-campus ordering</small><strong>Unlimited orders with OTP</strong><span>Scan the display QR while at the canteen<?= $open ? '.' : '; ordering is currently closed.' ?></span></div></div></div>
  <div class="col-md-4"><div class="hero-card"><span class="ico"><i class="bi bi-clock"></i></span><div><small>Canteen hours</small><strong><?= $open ? 'Open now' : 'Closed' ?> · <?= date('g:i A', strtotime($cfg['opening_time'])) ?>–<?= date('g:i A', strtotime($cfg['closing_time'])) ?></strong><?php if (!$open && $cfg['closure_message']): ?><span><?= e($cfg['closure_message']) ?></span><?php else: ?><span><?= $open ? 'Kitchen is cooking, order now' : 'Opens again at ' . date('g:i A', strtotime($cfg['opening_time'])) ?></span><?php endif; ?></div></div></div>
  <div class="col-md-4"><div class="hero-card"><span class="ico"><i class="bi bi-receipt"></i></span><div><small>Daily preorder</small><strong><?= empty($cfg['preorders_enabled']) ? 'Currently closed' : ($preorderedToday ? 'Already reserved today' : ($preorderAvailable ? 'One preorder available' : 'No active slot')) ?></strong><span>Off-site booking · ₹10 fee · <?= empty($cfg['preorders_enabled']) ? 'preorders paused by canteen' : ($preorderSlots ? 'pickup slots open' : 'check back later') ?></span></div></div></div>
</div>
<div id="voiceMsg" class="mb-3" aria-live="polite"></div>
<section class="preorder-panel ql-card p-3 p-md-4 mb-4"><div class="d-flex align-items-start gap-3"><span class="preorder-icon"><i class="bi bi-calendar2-check"></i></span><div class="flex-grow-1"><div class="d-flex flex-wrap align-items-center gap-2"><h5 class="mb-0">Pre-order from anywhere</h5><span class="badge rounded-pill text-bg-warning">₹10 service fee</span></div><p class="mb-2 mt-1 text-muted small"><?= empty($cfg['preorders_enabled']) ? 'Preorders are currently closed by the canteen. On-campus OTP orders remain available.' : ($preorderedToday ? 'You have already placed a preorder today. On-campus OTP orders remain available without a daily limit.' : 'Choose from up to two open pickup times, pay online, accept the refund policy, and collect faster when you arrive. One preorder per student each day.') ?></p>
<?php if ($preorderSlots): ?><div class="d-flex flex-wrap gap-2 mb-2"><?php foreach ($preorderSlots as $slot): ?><span class="badge text-bg-light border"><?= e($slot['slot_name']) ?> · <?= e(date('D M j', strtotime($slot['slot_date']))) ?> · <?= e(date('g:i A', strtotime($slot['start_time']))) ?>–<?= e(date('g:i A', strtotime($slot['end_time']))) ?> · <?= (int)$slot['max_capacity'] - (int)$slot['booked'] ?> left</span><?php endforeach; ?></div><?php endif; ?>
<?php if ($preorderAvailable): ?><a class="btn btn-teal" href="checkout.php?mode=preorder"><i class="bi bi-bag-check-fill me-1"></i>Build preorder from cart</a><?php elseif (empty($cfg['preorders_enabled'])): ?><button class="btn btn-outline-secondary" disabled>Preorders are closed</button><?php elseif ($preorderedToday): ?><button class="btn btn-outline-secondary" disabled>One preorder already used today</button><?php else: ?><button class="btn btn-outline-secondary" disabled>No preorder slot currently available</button><?php endif; ?></div></div></section>
<div class="marquee" aria-hidden="true"><div><?php for($k=0;$k<2;$k++) foreach(array_slice($items,0,10) as $mi) echo '<span>✦ '.e($mi['name']).'</span>'; ?></div></div>
<?php if ($reco): ?><h4 class="sec-title">Chef's picks for you</h4><div class="picks"><?php foreach ($reco as [$r, $why]): ?>
  <div class="pick"><span class="pe"><?= $foodEmoji[$r['name']] ?? ($r['is_vegetarian'] ? '🍛' : '🍗') ?></span><div><b><?= e($r['name']) ?></b><small><?= e($why) ?></small></div></div><?php endforeach; ?></div><?php endif; ?>
<h4 class="sec-title" id="menuTop">Our menu</h4>
<div class="filter-bar"><div class="chips" id="chips"><button type="button" class="on" data-c="">All</button><?php foreach ($cats as $c): ?><button type="button" data-c="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?></div><input id="q" class="form-control" placeholder="Search food…"><select id="cat" class="form-select"><option value="">All categories</option><?php foreach ($cats as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
<div id="noRes" class="text-center text-muted py-5 d-none">🍽️ Nothing matches that — try another dish.</div>
<div class="row g-3" id="grid"><?php foreach ($items as $i): ?>
  <div class="col-6 col-md-4 col-lg-3 food" data-name="<?= e(strtolower($i['name'])) ?>" data-cat="<?= e($i['category']) ?>">
   <div class="ql-card card food-card h-100 <?= $i['orderable'] ? '' : 'opacity-50' ?>">
    <?php
      $foodImages = ['Idli'=>'photo-1547592180-85f173990554','Dosa'=>'photo-1601050690597-df0568f70950','Poori'=>'photo-1601050690117-94f5f6fa8bd7','Vada'=>'photo-1601050690117-94f5f6fa8bd7','Veg Meals'=>'photo-1546069901-ba9599a7e63c','Fried Rice'=>'photo-1603133872878-684f208fb84b','Chicken Biryani'=>'photo-1589302168068-964664d93dc0','Chicken Noodles'=>'photo-1569718212165-3a8278d5f624','Chicken Rice'=>'photo-1603133872878-684f208fb84b','Sandwich'=>'photo-1528735602780-2552fd46c7af','Samosa'=>'photo-1601050690117-94f5f6fa8bd7','Tea'=>'photo-1571934811356-5cc061b6821f','Coffee'=>'photo-1495474472287-4d71bcdd2085','Fresh Juice'=>'photo-1600271886742-f049cd451bba'];
      $image = $i['image_path'] ?: '';
      if (!$image || !is_file(dirname(__DIR__) . '/' . $image)) {
          $imageId = $foodImages[$i['name']] ?? '';
          $image = $imageId ? 'https://images.unsplash.com/' . $imageId . '?auto=format&fit=crop&w=640&q=80' : '';
      } elseif (!preg_match('~^(https?:)?//~i', $image)) {
          $image = BASE_URL . '/' . ltrim($image, '/');
      }
    ?>
    <?php $emo = $foodEmoji[$i['name']] ?? ($i['is_vegetarian'] ? '🍛' : '🍗'); ?>
    <div class="food-img"><?php if ($image): ?><img src="<?= e($image) ?>" alt="<?= e($i['name']) ?>" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><div class="food-ph" hidden><span aria-hidden="true"><?= $emo ?></span></div><?php else: ?><div class="food-ph"><span aria-hidden="true"><?= $emo ?></span></div><?php endif; ?>
     <span class="vegmark <?= $i['is_vegetarian'] ? '' : 'nv' ?>" title="<?= $i['is_vegetarian'] ? 'Vegetarian' : 'Non-veg' ?>"></span><?php if ($i['offer_title']): ?><span class="offer-tag"><?= e($i['offer_title']) ?></span><?php endif; ?></div>
    <div class="card-body d-flex flex-column"><div class="d-flex justify-content-between"><strong><?= e($i['name']) ?></strong></div>
     <div class="meta"><i class="bi bi-clock me-1"></i>~<?= (int)$i['preparation_time_minutes'] ?> min · <?= e($i['category']) ?></div><div class="desc"><?= e($i['description']) ?></div>
     <div class="mt-auto"><div class="price">₹<?= number_format($i['unit_price_after_offer'], 2) ?><?php if ($i['unit_price_after_offer'] < $i['price']): ?> <s>₹<?= number_format($i['price'], 2) ?></s><?php endif; ?></div>
     <?php if ($i['orderable']): ?><?php if ($i['low_stock']): ?><div class="small text-danger">Only <?= (int)$i['stock_quantity'] ?> left</div><?php endif; ?>
      <div class="input-group input-group-sm mt-1" data-id="<?= $i['id'] ?>" data-name="<?= e($i['name']) ?>" data-price="<?= $i['price'] ?>">
       <button class="btn btn-outline-secondary minus">−</button><span class="form-control text-center qty">0</span><button class="btn btn-teal plus">+</button></div>
     <?php else: ?><span class="badge text-bg-secondary mt-1">Unavailable</span><?php endif; ?></div></div></div></div><?php endforeach; ?></div>
<div class="cartbar mt-4 d-none" id="bar"><div class="ql-card card p-3 d-flex flex-row justify-content-between align-items-center">
  <div><strong id="cnt">0</strong> items · <strong id="tot">₹0</strong> <span class="small text-muted">(final price & offers confirmed at checkout)</span></div>
  <div><button class="btn btn-outline-danger btn-sm me-2" id="clr">Clear</button><?php if ($canOtpOrder): ?><a class="btn btn-dark" id="checkout" href="verify_presence.php">Scan OTP to order</a><?php else: ?><button class="btn btn-secondary" disabled>On-campus ordering closed</button><?php endif; ?><?php if ($preorderAvailable): ?><a class="btn btn-teal ms-1" href="checkout.php?mode=preorder">Pre-order · +₹10</a><?php endif; ?></div></div></div>
<script src="<?= BASE_URL ?>/assets/js/cart.js"></script>
<script>
const paint = () => { const c = Cart.get();
  document.querySelectorAll('[data-id]').forEach(g => g.querySelector('.qty').textContent = c[g.dataset.id]?.qty || 0);
  document.getElementById('bar').classList.toggle('d-none', Cart.count() === 0);
  document.getElementById('cnt').textContent = Cart.count(); document.getElementById('tot').textContent = rupee(Cart.total()); };
document.querySelectorAll('[data-id]').forEach(g => {
  const q = () => Cart.get()[g.dataset.id]?.qty || 0;
  g.querySelector('.plus').onclick = () => Cart.set(g.dataset.id, q() + 1, g.dataset.name, +g.dataset.price);
  g.querySelector('.minus').onclick = () => Cart.set(g.dataset.id, q() - 1, g.dataset.name, +g.dataset.price); });
document.getElementById('clr').onclick = () => Cart.clear();
document.addEventListener('cartchange', paint); paint();
const voice = document.getElementById('voice'), voiceMsg = document.getElementById('voiceMsg');
const ov = document.getElementById('voiceOv'), tr = document.getElementById('transcript'), vState = document.getElementById('voiceState'), vText = document.getElementById('voiceText');
const canPreorder = <?= $preorderAvailable ? 'true' : 'false' ?>;
const canOtpOrder = <?= $canOtpOrder ? 'true' : 'false' ?>;
const numberWords = {one:1,won:1,two:2,to:2,too:2,three:3,four:4,for:4,five:5,six:6,seven:7,eight:8,nine:9,ten:10,ezhu:7,ettu:8,pathu:10,oru:1,ondru:1,onnu:1,rendu:2,irandu:2,rental:2,moonru:3,moonu:3,munu:3,naalu:4,nalu:4,anju:5,ainthu:5,aaru:6,'ஒரு':1,'ஒன்று':1,'ஒண்ணு':1,'ரெண்டு':2,'இரண்டு':2,'மூன்று':3,'மூணு':3,'நான்கு':4,'நாலு':4,'அஞ்சு':5,'ஐந்து':5,'ஆறு':6};
const aliases = {dosa:['dosai','dosha','dosas','dhosa','dosay','thosai','thosa','தோசை','தோச'], idli:['idly','iddly','idle','itli','iddli','eddly','இட்லி'], poori:['puri','pori','poory','poories','பூரி'], vada:['vadai','wada','vara','vadas','வடை','மெது வடை'], 'fried rice':['friedrice','ஃப்ரைட் ரைஸ்','வறுத்த சாதம்'], 'chicken biryani':['biriyani','briyani','biryani','beriyani','biryany','பிரியாணி','சிக்கன் பிரியாணி'], 'chicken noodles':['noodles','நூடுல்ஸ்','சிக்கன் நூடுல்ஸ்'], 'chicken rice':['சிக்கன் ரைஸ்'], sandwich:['sandwitch','சாண்ட்விச்'], samosa:['samosas','somosa','samosha','சமோசா'], tea:['chai','chaya','tee','தேநீர்','டீ'], coffee:['kaapi','kafi','kofi','coffe','காபி'], 'fresh juice':['juice','ஜூஸ்','பழச்சாறு'], sambar:['சாம்பார்'], 'veg meals':['meals','meal','சாப்பாடு','சைவ சாப்பாடு','வெஜ் மீல்ஸ்']};
const clean = s => s.toLowerCase().replace(/[.,!?]/g, ' ').replace(/\s+/g, ' ').trim();
const lev = (a, b) => { const d = Array.from({length: a.length + 1}, (_, i) => [i]); for (let j = 1; j <= b.length; j++) d[0][j] = j;
  for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++) d[i][j] = Math.min(d[i-1][j] + 1, d[i][j-1] + 1, d[i-1][j-1] + (a[i-1] === b[j-1] ? 0 : 1)); return d[a.length][b.length]; };
const groups = () => [...document.querySelectorAll('[data-id]')];
const keywordsOf = g => { const name = clean(g.dataset.name); return [name, ...Object.entries(aliases).filter(([k]) => name === k || name.includes(k)).flatMap(([, v]) => v.map(clean))]; };
const findItem = text => {
  const t = clean(text); if (!t) return null; const all = groups();
  // 1) exact phrase / alias (longest keyword wins so "chicken rice" beats "rice")
  let best = null, bl = 0;
  all.forEach(g => keywordsOf(g).forEach(w => { if (w && t.includes(w) && w.length > bl) { best = g; bl = w.length; } }));
  if (best) return best;
  // 2) every meaningful word of the name is present
  best = all.find(g => { const ws = clean(g.dataset.name).split(' ').filter(w => w.length > 2); return ws.length && ws.every(w => t.includes(w)); });
  if (best) return best;
  // 3) fuzzy: speech engines often mishear (e.g. "dosay", "idle ee")
  const toks = t.split(' ').filter(w => w.length >= 4);
  return all.find(g => keywordsOf(g).some(k => k.length >= 4 && !/[^\x00-\x7f]/.test(k) && k.split(' ').every(kw => toks.some(w => lev(w, kw) <= (kw.length > 5 ? 2 : 1))))) || null;
};
const quantityIn = text => {
  const wordPattern = Object.keys(numberWords).sort((a, b) => b.length - a.length).map(w => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
  const m = clean(text).match(new RegExp(`(?:^|\\s)(\\d+|${wordPattern})(?=\\s|$)`));
  return m ? Math.max(1, Math.min(20, numberWords[m[1]] || parseInt(m[1], 10) || 1)) : 1;
};
// "two idli and one coffee" -> several items; each part is matched on its own
const parseOrder = text => {
  const parts = clean(text).split(/\s*(?:,|&|\+|\band\b|\balso\b|\bthen\b|மற்றும்|\bum\b|\bandha\b)\s*/).filter(Boolean);
  const out = new Map();
  (parts.length ? parts : [clean(text)]).forEach(p => { const g = findItem(p); if (g) out.set(g, (out.get(g) || 0) + quantityIn(p)); });
  if (!out.size) { const g = findItem(text); if (g) out.set(g, quantityIn(text)); }
  return out;
};
const addSpokenOrder = text => {
  const found = parseOrder(text);
  if (!found.size) { voiceMsg.innerHTML = `<div class="alert alert-danger">I heard “${esc(text)}”, but could not match a menu item. Try “rendu dosa” or “இரண்டு இட்லி”.</div>`; return false; }
  const lines = [];
  found.forEach((qty, g) => { const cur = Cart.get()[g.dataset.id]?.qty || 0; Cart.set(g.dataset.id, Math.min(20, cur + qty), g.dataset.name, +g.dataset.price);
    lines.push(`${Math.min(20, cur + qty)} × ${esc(g.dataset.name)}`); const card = g.closest('.food-card'); card.classList.remove('added'); void card.offsetWidth; card.classList.add('added'); });
  voiceMsg.innerHTML = `<div class="alert alert-success d-flex align-items-center flex-wrap gap-2"><span><i class="bi bi-check-circle me-1"></i>Cart updated: <strong>${lines.join(', ')}</strong> from “${esc(text)}”.</span>${canOtpOrder ? '<a class="btn btn-sm btn-dark ms-auto" href="verify_presence.php">Scan OTP to order</a>' : ''}${canPreorder ? '<a class="btn btn-sm btn-teal" href="checkout.php?mode=preorder">Pre-order · +₹10</a>' : ''}</div>`;
  document.getElementById('bar').classList.add('bump'); setTimeout(() => document.getElementById('bar').classList.remove('bump'), 400);
  return true;
};
// ---- voice recognition ----
const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
let rec = null, gotResult = false, failed = false, timer = null, lastInterim = '';
const setOv = (state, msg) => { ov.classList.toggle('idle', state !== 'listen'); vState.textContent = msg; };
const closeVoice = () => { try { rec && rec.abort(); } catch (e) {} clearTimeout(timer); ov.classList.remove('show'); document.body.style.overflow = ''; };
const startListening = () => {
  if (!Speech) { setOv('idle', 'Voice not supported here — type your order below (Chrome/Edge support the mic)'); return; }
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);
  if (!window.isSecureContext && !local) { setOv('idle', 'Browsers only allow the mic on https:// or localhost. Type your order below, or open the site via localhost / https.'); return; }
  try { rec && rec.abort(); } catch (e) {}
  rec = new Speech(); rec.lang = document.getElementById('voiceLang').value; rec.interimResults = true; rec.continuous = false; rec.maxAlternatives = 5;
  gotResult = false; failed = false; lastInterim = ''; tr.textContent = '…';
  rec.onstart = () => { setOv('listen', 'Listening… speak now'); clearTimeout(timer); timer = setTimeout(() => { try { rec.stop(); } catch (e) {} }, 9000); };
  rec.onresult = e => {
    const res = e.results[e.results.length - 1]; tr.textContent = res[0].transcript; lastInterim = res[0].transcript;
    if (!res.isFinal) return; gotResult = true;
    const alts = [...res].map(r => r.transcript); const text = alts.find(t => parseOrder(t).size) || alts[0];
    tr.textContent = text; const ok = addSpokenOrder(text);
    setOv('idle', ok ? 'Added to your cart ✔' : 'Could not match — try again'); if (ok) setTimeout(closeVoice, 1100);
  };
  rec.onerror = e => { failed = true; clearTimeout(timer);
    const m = {'no-speech': 'I did not hear anything — tap “Listen again”.', network: 'Speech service unreachable (needs internet; Chrome/Edge). You can type instead.', 'not-allowed': 'Microphone is blocked — click the lock icon in the address bar, allow the mic, then retry.', 'service-not-allowed': 'This browser blocked speech recognition. Use Chrome or Edge, or type below.', 'language-not-supported': 'That voice language is not supported here. Pick the other language or type below.', 'audio-capture': 'No microphone found. Plug one in or type your order below.', aborted: 'Listening stopped.'};
    setOv('idle', m[e.error] || `Voice failed (${e.error}). Type your order below.`); };
  rec.onspeechend = () => { try { rec.stop(); } catch (e) {} };
  rec.onend = () => { clearTimeout(timer); if (gotResult || failed) return;
    // engine stopped before marking the result final: still use what we heard
    if (lastInterim.trim()) { gotResult = true; tr.textContent = lastInterim; const ok = addSpokenOrder(lastInterim); setOv('idle', ok ? 'Added to your cart ✔' : 'Could not match — try again'); if (ok) setTimeout(closeVoice, 1100); return; }
    setOv('idle', 'I did not catch that — tap “Listen again”.'); };
  try { rec.start(); } catch (e) { setOv('idle', 'Could not start the mic (' + e.message + '). Type your order below.'); }
};
voice.onclick = () => { ov.classList.add('show'); document.body.style.overflow = 'hidden'; vText.value = ''; startListening(); };
document.getElementById('voiceRetry').onclick = startListening; document.getElementById('voiceClose').onclick = closeVoice;
ov.addEventListener('click', e => { if (e.target === ov) closeVoice(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeVoice(); });
const typedGo = () => { const t = vText.value.trim(); if (!t) return; tr.textContent = t; if (addSpokenOrder(t)) { setOv('idle', 'Added to your cart ✔'); vText.value = ''; setTimeout(closeVoice, 900); } else setOv('idle', 'Could not match — try “2 dosa”'); };
document.getElementById('vchips').onclick = e => { const b = e.target.closest('button'); if (!b) return; vText.value = b.textContent; typedGo(); };
document.getElementById('voiceGo').onclick = typedGo; vText.onkeydown = e => { if (e.key === 'Enter') typedGo(); };
const searchInput = document.getElementById('q'), categoryInput = document.getElementById('cat');
const filt = () => { const t = searchInput.value.toLowerCase(), c = categoryInput.value; let n = 0;
  document.querySelectorAll('.food').forEach(f => { const show = f.dataset.name.includes(t) && (!c || f.dataset.cat === c); f.classList.toggle('d-none', !show); if (show) n++; });
  document.getElementById('noRes').classList.toggle('d-none', n > 0); };
searchInput.oninput = categoryInput.onchange = filt;
document.querySelectorAll('#chips button').forEach(b => b.onclick = () => { categoryInput.value = b.dataset.c; document.querySelectorAll('#chips button').forEach(x => x.classList.toggle('on', x === b)); filt(); });
</script>
<?php require __DIR__ . '/../includes/footer.php';
