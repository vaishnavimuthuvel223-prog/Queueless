<?php require_once __DIR__ . '/../includes/functions.php'; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>QueueLess · Live Canteen Board</title>
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
<style>
:root{--ink:#21150f;--cream:#fff9f0;--orange:#f97316;--amber:#ffb347;--green:#22a06b}
*{box-sizing:border-box} body{margin:0;background:radial-gradient(circle at 12% 0,#48250f 0,#21130d 35%,#120e0b 100%);color:var(--cream);font-family:system-ui,"Segoe UI",sans-serif;min-height:100vh;overflow-x:hidden}
.board{max-width:1800px;margin:auto;padding:clamp(14px,2vw,32px);min-height:100vh;display:grid;grid-template-columns:1.15fr 1fr .95fr;grid-template-rows:auto minmax(320px,1fr) auto;gap:clamp(12px,1.5vw,24px)}
.topbar{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:16px}.brand{display:flex;align-items:center;gap:14px}.brand-mark{width:54px;height:54px;border-radius:18px;display:grid;place-items:center;background:linear-gradient(145deg,#fb923c,#ea580c);font-size:1.8rem;box-shadow:0 8px 28px #f9731644}.brand h1{font-size:clamp(1.45rem,2.6vw,2.7rem);margin:0;font-weight:850;letter-spacing:-.04em}.brand small{color:#d4a786;letter-spacing:.16em;text-transform:uppercase;font-weight:700}.top-right{display:flex;align-items:center;gap:12px;text-align:right}.clock{font-size:clamp(1.2rem,2vw,2rem);font-weight:750;font-variant-numeric:tabular-nums}.open-pill{border-radius:99px;padding:7px 13px;background:#164b36;color:#9cf2c2;font-size:.8rem;font-weight:850;letter-spacing:.12em}.open-pill.closed{background:#632b21;color:#ffb3a5}.panel{background:linear-gradient(145deg,#392619ee,#281b14f2);border:1px solid #ffffff16;border-radius:24px;padding:clamp(16px,2vw,30px);box-shadow:0 16px 45px #0005;position:relative;overflow:hidden;animation:rise .5s ease both}.panel:after{content:"";position:absolute;width:180px;height:180px;right:-85px;top:-95px;border-radius:50%;background:#f9731611;pointer-events:none}.panel h2{display:flex;align-items:center;gap:10px;font-size:clamp(.8rem,1.3vw,1.15rem);letter-spacing:.16em;text-transform:uppercase;color:#ffbd83;margin:0 0 16px;font-weight:850}.now{grid-row:2;display:flex;flex-direction:column;justify-content:space-between;background:linear-gradient(145deg,#78350f,#422414 60%,#301c12);border-color:#fb923c55}.now h2{color:#ffd0a6}.now-number{font-size:clamp(6rem,16vw,15rem);line-height:.86;font-weight:950;letter-spacing:-.09em;color:#fff;text-shadow:0 0 38px #fb923c66;font-variant-numeric:tabular-nums;animation:numberIn .55s cubic-bezier(.2,.8,.2,1)}.now-sub{font-size:clamp(1rem,1.8vw,1.55rem);color:#ffcc9e;font-weight:650}.now-sub span{color:white}.call-banner{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#1b120d66;border:1px solid #fbbf2444;border-radius:16px;padding:12px 15px}.call-banner strong{font-size:clamp(1rem,1.7vw,1.45rem)}.sound-btn{border:1px solid #ffd2ac55;background:#fff1;color:white;border-radius:99px;padding:9px 13px;font-weight:700;cursor:pointer;white-space:nowrap}.sound-btn:hover{background:#fff2}.column{display:grid;gap:clamp(12px,1.5vw,24px);grid-template-rows:1fr 1fr}.token-list{display:flex;flex-wrap:wrap;gap:10px;align-content:flex-start}.token{display:inline-flex;align-items:center;justify-content:center;min-width:74px;min-height:60px;padding:7px 14px;border-radius:16px;background:#fff;color:#371d0f;font-size:clamp(1.4rem,3vw,2.8rem);font-weight:900;font-variant-numeric:tabular-nums;box-shadow:0 7px 18px #0002;animation:pop .35s ease both}.preparing .token{background:#ffc861;color:#452500}.ready .token{background:#62dda4;color:#063820}.called-list .token{background:#fbbf24;color:#422006}.waiting .token{background:#ffc2a0;color:#4d1b0a}.empty{color:#bc9c81;font-size:1.05rem}.not-collected{border-color:#e8756044}.not-collected h2{color:#ff9a85}.bottom{grid-column:1/-1;display:grid;grid-template-columns:1.1fr auto auto;align-items:center;gap:14px}.stats{display:flex;gap:10px;flex-wrap:wrap}.stat{background:#ffffff12;border:1px solid #ffffff14;border-radius:14px;padding:10px 14px;color:#d7bda7}.stat b{color:white}.otp{display:flex;align-items:center;gap:14px;border:1px solid #f9731644;border-radius:18px;padding:9px 13px;background:#21150fe8}.otp small{display:block;color:#cea98b;font-size:.7rem;letter-spacing:.1em;font-weight:800}.otp-code{font-size:1.5rem;letter-spacing:.16em;color:#ffd09f;font-weight:900;font-variant-numeric:tabular-nums}.qr{background:white;padding:4px;border-radius:8px;min-width:52px;min-height:52px}.qr img{display:block}.updated{font-size:.8rem;color:#b99678;text-align:right}.updated .dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#31cf84;margin-right:7px;box-shadow:0 0 10px #31cf84;animation:pulse 1.5s infinite}.error{color:#ffb2a1}.announcement{position:fixed;inset:0;display:none;place-items:center;z-index:5;background:#130c09dd;backdrop-filter:blur(12px);text-align:center}.announcement.show{display:grid;animation:fade .25s ease}.announcement-card{padding:40px;border-radius:30px;background:linear-gradient(145deg,#7c2d12,#3d2112);border:2px solid #fb923c;box-shadow:0 25px 80px #0009;animation:pop .35s ease}.announcement-card small{letter-spacing:.2em;color:#ffd0a6;font-weight:800}.announcement-card strong{display:block;font-size:clamp(6rem,22vw,16rem);line-height:1}.announcement-card span{font-size:clamp(1.2rem,3vw,2.3rem);font-weight:800;color:#ffc48f}
@keyframes rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}@keyframes pop{from{transform:scale(.86);opacity:0}to{transform:scale(1);opacity:1}}@keyframes numberIn{from{transform:scale(.8);opacity:.4}to{transform:scale(1);opacity:1}}@keyframes pulse{50%{opacity:.4}}@keyframes fade{from{opacity:0}to{opacity:1}}
@media(max-width:900px){.board{grid-template-columns:1fr 1fr;grid-template-rows:auto auto auto auto}.topbar,.bottom{grid-column:1/-1}.now{grid-row:auto;min-height:300px}.column{grid-template-rows:auto auto}.bottom{grid-template-columns:1fr auto}.updated{grid-column:1/-1;text-align:left}}
@media(max-width:600px){.board{display:flex;flex-direction:column}.topbar{align-items:flex-start}.top-right{display:block}.brand-mark{width:42px;height:42px;border-radius:14px}.now{min-height:300px}.now-number{font-size:clamp(7rem,42vw,12rem)}.column{display:contents}.panel{min-height:160px}.bottom{display:flex;align-items:flex-start;flex-direction:column}.otp{width:100%;justify-content:space-between}.updated{text-align:left}}
@media(prefers-reduced-motion:reduce){*,*:before,*:after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important}}
.bottom{grid-template-columns:minmax(0,1fr) minmax(380px,auto) minmax(0,1fr);padding:clamp(14px,1.7vw,24px);border:1px solid #ffffff18;border-radius:24px;background:linear-gradient(120deg,#25170fe8,#382116e8);box-shadow:0 14px 35px #0004}
.stats{align-items:center}.stat{border-radius:14px;padding:12px 16px}.stat:first-child{background:#f9731622;border-color:#fb923c66;color:#ffd0a6}.stat:first-child b{display:block;font-size:1.55rem;line-height:1.1;margin-top:4px;font-variant-numeric:tabular-nums}
.otp{justify-self:center;justify-content:center;gap:clamp(18px,3vw,36px);min-width:min(100%,480px);padding:18px 24px;border-radius:22px;border-color:#fb923c88;background:linear-gradient(140deg,#4a2816,#21150f);box-shadow:0 0 30px #f9731626;text-align:center}
.otp small{font-size:.78rem}.otp-code{font-size:clamp(3.2rem,5vw,5rem);line-height:1.12;letter-spacing:.16em;text-shadow:0 0 24px #fb923c55}
.qr{width:128px;height:128px;min-width:128px;min-height:128px;padding:8px;border-radius:14px;display:grid;place-items:center;box-shadow:0 8px 22px #0004}.qr canvas,.qr img{width:112px!important;height:112px!important}
.updated{justify-self:end;line-height:1.8}
@media(max-width:900px){.bottom{grid-template-columns:1fr minmax(360px,auto);}.stats{grid-column:1/-1;justify-content:center}.otp{grid-column:1/-1;grid-row:2}.updated{grid-column:1/-1;justify-self:center;text-align:center}}
@media(max-width:600px){.bottom{align-items:stretch;gap:14px}.stats{justify-content:center}.otp{width:min(100%,480px);min-width:0;align-self:center;gap:14px;padding:14px 12px}.otp-code{font-size:clamp(2.5rem,12vw,3.6rem)}.qr{width:100px;height:100px;min-width:100px;min-height:100px;padding:6px}.qr canvas,.qr img{width:88px!important;height:88px!important}.updated{align-self:center;text-align:center}}
</style>
</head>
<body>
<main class="board">
 <header class="topbar"><div class="brand"><div class="brand-mark">🍳</div><div><small>QueueLess live board</small><h1 id="name">College Canteen</h1></div></div>
  <div class="top-right"><div><div class="clock" id="time">--:--</div><span id="date" class="text-secondary">Connecting…</span></div><span class="open-pill" id="open">CONNECTING</span><span id="notice" class="text-warning small"></span></div>
 </header>
 <section class="panel now"><div><h2><i class="bi bi-megaphone-fill"></i> Now calling</h2><div class="now-number" id="serving">—</div><div class="now-sub" id="callText">Your order will appear here</div></div>
  <div class="call-banner"><strong>Token <span id="callToken">—</span> · please collect</strong><button class="sound-btn" id="sound"><i class="bi bi-volume-up-fill"></i> Enable voice</button></div>
 </section>
 <div class="column">
  <section class="panel preparing"><h2><i class="bi bi-fire"></i> Preparing</h2><div class="token-list" id="prep"></div></section>
  <section class="panel waiting"><h2><i class="bi bi-hourglass-split"></i> In the queue</h2><div class="token-list" id="next"></div></section>
 </div>
 <div class="column">
  <section class="panel ready"><h2><i class="bi bi-bag-check-fill"></i> Ready to collect</h2><div class="small text-secondary mb-2">Awaiting a call</div><div class="token-list" id="ready"></div><div class="small text-secondary mt-3 mb-2">Called · awaiting pickup</div><div class="token-list called-list" id="called"></div></section>
  <section class="panel not-collected"><h2><i class="bi bi-exclamation-circle-fill"></i> Not collected</h2><div class="token-list" id="missed"></div></section>
 </div>
 <footer class="bottom">
  <div class="stats"><div class="stat">Orders still in queue <b id="active">0</b></div><div class="stat">Crowd <b id="crowd">—</b></div></div>
  <div class="otp"><div><small>SCAN QR OR ENTER OTP</small><div class="otp-code" id="otp">··· ···</div><small>New code in <span id="left">--</span>s</small></div><div class="qr" id="qr"></div></div>
  <div class="updated"><span class="dot"></span><span id="status">Live updates</span><br><span id="updatedAt">Waiting for connection</span></div>
 </footer>
</main>
<div class="announcement" id="announcement"><div class="announcement-card"><small>PLEASE COME COLLECT YOUR ORDER</small><strong id="announceToken">—</strong><span>Token <b id="announceRepeat">—</b>, please come and collect!</span></div></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
const $=id=>document.getElementById(id),tokenList=(items,empty)=>items&&items.length?items.map(t=>`<span class="token">#${Number(t)}</span>`).join(''):`<span class="empty">${empty}</span>`;
let lastCode='',lastAnnouncementId=0,lastCalledToken=null,announcementQueue=Promise.resolve(),audioEnabled=false;const pendingVoice=new Set();
const speakToken=token=>{
 if(!('speechSynthesis'in window))return;
 if(!audioEnabled){pendingVoice.add(token);return;}
 announcementQueue=announcementQueue.then(async()=>{
  for(let n=0;n<2;n++){
   const utterance=new SpeechSynthesisUtterance(`Token ${token}, please come and collect your order.`);
   utterance.lang='en-IN';utterance.rate=.88;utterance.pitch=1;
   $('announceToken').textContent='#'+token;$('announceRepeat').textContent='#'+token;$('announcement').classList.add('show');
   await new Promise(resolve=>{utterance.onend=resolve;utterance.onerror=resolve;window.speechSynthesis.speak(utterance);});
   if(n===0)await new Promise(resolve=>setTimeout(resolve,700));
  }
  setTimeout(()=>$('announcement').classList.remove('show'),2500);
 });
};
$('sound').onclick=()=>{
 if(!('speechSynthesis'in window)){$('sound').disabled=true;$('sound').textContent='Voice unavailable';return;}
 audioEnabled=true;
 window.speechSynthesis.cancel();const test=new SpeechSynthesisUtterance('Voice announcements enabled');test.lang='en-IN';window.speechSynthesis.speak(test);
 $('sound').innerHTML='<i class="bi bi-volume-up-fill"></i> Voice on';
 pendingVoice.forEach(speakToken);pendingVoice.clear();
};
if(!('speechSynthesis'in window)){$('sound').disabled=true;$('sound').textContent='Voice unavailable';}
async function tick(){
 try{
  const response=await fetch('../api/queue_status.php',{cache:'no-store'});if(!response.ok)throw new Error('Queue service unavailable');
  const d=await response.json();if(!d.ok)throw new Error('Queue service returned an error');
  $('name').textContent=d.canteen;$('time').textContent=d.time;$('date').textContent=d.date;
  $('open').textContent=d.open?'CANTEEN OPEN':'CANTEEN CLOSED';$('open').classList.toggle('closed',!d.open);
  $('notice').textContent=d.open?'':(d.closure_message||'Canteen is closed right now');
  $('serving').textContent=d.now_serving??'—';$('callToken').textContent=d.now_serving===null?'—':'#'+d.now_serving;
  $('callText').textContent=d.now_serving===null?'Your order will appear here':'Ready orders · call a token at the counter';
  $('prep').innerHTML=tokenList(d.preparing,'No orders cooking right now');
  $('next').innerHTML=tokenList(d.next,'No one waiting — enjoy the calm!');
  $('ready').innerHTML=tokenList(d.ready,'Fresh food will appear here');
  $('called').innerHTML=tokenList(d.called,'No tokens called yet');
  $('missed').innerHTML=tokenList(d.missed,'Nothing waiting to be collected');
  $('crowd').textContent=d.crowd.toUpperCase();$('active').textContent=d.active;
  const callStateKey='ql_now_call_'+d.date;
  if(lastCalledToken===null){
   try{const saved=JSON.parse(localStorage.getItem(callStateKey)||'null');if(saved){lastAnnouncementId=Number(saved.id)||0;lastCalledToken=Number(saved.token)||null;}}catch(e){}
  }
  const calls=d.announcements||[];
  if(calls.length){
   const initialSync=lastAnnouncementId===0;
   const unseen=calls.filter(call=>Number(call.id)>lastAnnouncementId);
   const announcementsToProcess=initialSync?unseen.slice(-1):unseen;
   announcementsToProcess.forEach(call=>{
    lastAnnouncementId=Number(call.id);
    lastCalledToken=Number(call.token_number);
    try{localStorage.setItem(callStateKey,JSON.stringify({id:lastAnnouncementId,token:lastCalledToken}))}catch(e){}
    if(!initialSync||Date.now()-new Date(call.created_at.replace(' ','T')).getTime()<30000)speakToken(lastCalledToken);
   });
  }
  if(lastCalledToken!==null){
   $('serving').textContent=lastCalledToken;$('callToken').textContent='#'+lastCalledToken;
   $('callText').textContent='Admin called this token · please collect now';
  }
  const oResp=await fetch('../api/generate_otp.php',{cache:'no-store'});if(!oResp.ok)throw new Error('Verification display unavailable');
  const o=await oResp.json();$('otp').textContent=o.code.replace(/(\d{3})(\d{3})/,'$1 $2');$('left').textContent=o.seconds_left;
  if(o.code!==lastCode&&window.QRCode){lastCode=o.code;$('qr').innerHTML='';new QRCode($('qr'),{text:o.qr,width:112,height:112});qrReady=true;}
  $('status').textContent=d.open?'Live updates':'Online ordering paused';$('status').classList.remove('error');$('updatedAt').textContent='Updated '+new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',second:'2-digit'});
 }catch(e){$('open').textContent='RECONNECTING';$('status').textContent='Connection issue';$('status').classList.add('error');}
}
tick();setInterval(tick,2500);
</script>
</body>
</html>
