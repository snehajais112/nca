(function(){
  var sh=document.getElementById('hrshell'); if(!sh) return;
  var b=document.getElementById('hrburger'), sc=document.getElementById('hrscrim');
  function tg(o){ sh.classList.toggle('menu-open',o); }
  if(b) b.onclick=function(){ tg(!sh.classList.contains('menu-open')); };
  if(sc) sc.onclick=function(){ tg(false); };
  var bell=document.getElementById('hrbell'), p=document.getElementById('hrbellP'), L=document.getElementById('hrbellL'), N=document.getElementById('hrbellN');
  if(!bell) return;
  bell.onclick=function(e){ e.stopPropagation(); p.classList.toggle('open'); };
  document.addEventListener('click',function(e){ if(!p.contains(e.target)) p.classList.remove('open'); });
  function ago(ts){var d=Math.max(0,Math.floor(Date.now()/1000)-ts); return d<60?'just now':d<3600?Math.floor(d/60)+' min ago':d<86400?Math.floor(d/3600)+' hr ago':Math.floor(d/86400)+' day ago';}
  function load(){
    fetch('api/notifications.php',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){
      if(!d||!d.success) return;
      var it=d.items.filter(function(i){return i.type==='hr';}).slice(0,8);
      N.textContent=it.length; N.style.display=it.length?'flex':'none'; L.textContent='';
      if(!it.length){ var x=document.createElement('div'); x.className='bempty'; x.textContent='Nothing needs your attention.'; L.appendChild(x); return; }
      it.forEach(function(i){ var a=document.createElement('a'); a.href=i.url; var t=document.createElement('b'); t.textContent=i.title;
        var s=document.createElement('span'); s.textContent=i.text||''; var m=document.createElement('small'); m.textContent=ago(i.ts); a.appendChild(t); a.appendChild(s); a.appendChild(m); L.appendChild(a); });
    }).catch(function(){});
  }
  load(); setInterval(load,60000);
})();
(function(){
  var b=document.getElementById('hrprof'), p=document.getElementById('hrprofP'); if(!b||!p) return;
  b.onclick=function(e){ e.stopPropagation(); p.classList.toggle('open'); var bp=document.getElementById('hrbellP'); if(bp) bp.classList.remove('open'); };
  document.addEventListener('click',function(e){ if(!p.contains(e.target)) p.classList.remove('open'); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') p.classList.remove('open'); });
})();
