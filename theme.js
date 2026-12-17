(function(){
  document.documentElement.classList.add('js');
  const nav=document.querySelector('.ql-nav');
  addEventListener('scroll',()=>nav&&nav.classList.toggle('scrolled',scrollY>8),{passive:true});

  /* Reveal-on-scroll. Safe version: anything already on screen is shown at once,
     and a timer shows everything else, so nothing can stay invisible/collapsed. */
  const sel='.food,.ql-card,.metric-card,.admin-hero,.table-responsive,.sec-title,.marquee,.alert,.hero-card';
  const els=[...document.querySelectorAll(sel)].filter(el=>!el.closest('.cartbar,.voice-ov,.food-card')&&!el.classList.contains('reveal'));
  const showAll=()=>els.forEach(el=>el.classList.add('in'));
  if('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches){
    const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.05,rootMargin:'0px 0px -4% 0px'});
    els.forEach((el,i)=>{
      const r=el.getBoundingClientRect();
      if(r.top<innerHeight){el.classList.add('in');return}
      el.classList.add('reveal');el.style.setProperty('--d',(i%4)*0.05+'s');io.observe(el);
    });
    setTimeout(showAll,2500);
  } else showAll();

  document.addEventListener('click',e=>{
    const b=e.target.closest('.btn');if(!b)return;
    const r=b.getBoundingClientRect(),s=Math.max(r.width,r.height),d=document.createElement('span');
    d.className='ripple';d.style.cssText=`width:${s}px;height:${s}px;left:${e.clientX-r.left-s/2}px;top:${e.clientY-r.top-s/2}px`;
    b.appendChild(d);setTimeout(()=>d.remove(),600);
  });
  document.querySelectorAll('[data-count]').forEach(el=>{
    const to=+el.dataset.count;let n=0;const t=setInterval(()=>{n+=Math.max(1,Math.ceil(to/30));if(n>=to){n=to;clearInterval(t)}el.textContent=n},30);
  });

  /* Floating food layer (student pages only) */
  if(document.body.classList.contains('ql-dark')){
    const foods=['🍛','🥘','🍲','🍜','🍕','🍔','🌮','🥞','🍩','☕','🥗','🍗','🍤','🧁','🍟','🥟','🍱','🍵','🥪','🍚','🧃','🍳'];
    const layer=document.createElement('div');layer.className='ql-floatfood';layer.setAttribute('aria-hidden','true');
    const n=innerWidth<700?12:20;
    for(let i=0;i<n;i++){
      const s=document.createElement('span');
      s.textContent=foods[(i*7+3)%foods.length];
      const size=26+Math.random()*34;
      s.style.cssText=`left:${(i/n*100+Math.random()*(100/n)).toFixed(1)}%;--s:${size.toFixed(0)}px;--dur:${(14+Math.random()*16).toFixed(1)}s;--del:${(-Math.random()*26).toFixed(1)}s;--sway:${(20+Math.random()*50).toFixed(0)}px;--rot:${(Math.random()*50-25).toFixed(0)}deg;--o:${(.14+Math.random()*.2).toFixed(2)}`;
      layer.appendChild(s);
    }
    document.body.prepend(layer);
  }
})();
