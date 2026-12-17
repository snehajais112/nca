/* Admin: hamburger menu + notification bell (polls api/notifications.php every 30s). */
(function(){
  var top=document.querySelector('.top'); if(!top) return;
  var nav=top.querySelector(':scope > div'); if(!nav) return;
  nav.classList.add('nav');
  var SEEN='nca_admin_notif_seen', LAST='nca_admin_notif_last';
  var seen=parseInt(localStorage.getItem(SEEN)||'0',10), known=null;
  var ICON={enquiry:'?',admission:'\uD83D\uDCDD',student:'\uD83D\uDC64'}; ICON.enquiry='\u2709'; ICON.hr='\uD83D\uDC65';

  var right=document.createElement('div'); right.className='hd-right';
  var bell=document.createElement('button'); bell.className='nbell'; bell.type='button'; bell.setAttribute('aria-label','Notifications');
  bell.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg><span class="nb">0</span>';
  var burger=document.createElement('button'); burger.className='menu-toggle'; burger.type='button'; burger.setAttribute('aria-label','Menu'); burger.innerHTML='&#9776;';
  top.insertBefore(right,nav); right.appendChild(bell); right.appendChild(burger);
  // desktop: keep bell next to the links (right side)
  function place(){ if(window.innerWidth>1000){ if(bell.parentNode!==nav) nav.insertBefore(bell,nav.firstChild);} else if(bell.parentNode!==right) right.insertBefore(bell,burger); }
  place(); window.addEventListener('resize',place);
  burger.onclick=function(){ top.classList.toggle('open'); };

  var panel=document.createElement('div'); panel.className='npanel';
  panel.innerHTML='<div class="nhead"><span>Notifications</span><button type="button" id="nRead">Mark all read</button></div><div class="nsum" id="nSum"></div><div class="nlist" id="nList"><div class="nempty">Loading&hellip;</div></div>';
  document.body.appendChild(panel);
  var toasts=document.createElement('div'); toasts.className='ntoast'; document.body.appendChild(toasts);
  var items=[];

  function ago(ts){ var d=Math.max(0,Math.floor(Date.now()/1000)-ts); if(d<60)return 'just now'; if(d<3600)return Math.floor(d/60)+' min ago'; if(d<86400)return Math.floor(d/3600)+' hr ago'; return Math.floor(d/86400)+' day ago'; }
  function el(t,c,x){var e=document.createElement(t); if(c)e.className=c; if(x!==undefined)e.textContent=x; return e;}

  function render(counts){
    var unread=items.filter(function(i){return i.ts>seen;}).length;
    var nb=bell.querySelector('.nb'); nb.textContent=unread>99?'99+':unread; bell.classList.toggle('has',unread>0);
    var sum=panel.querySelector('#nSum'); sum.textContent='';
    var a1=el('a','', counts.enquiries+' new enquiries'); a1.href='enquiries.php';
    var a2=el('a','', counts.admissions+' pending admissions'); a2.href='admissions.php';
    sum.appendChild(a1); sum.appendChild(a2);
    var list=panel.querySelector('#nList'); list.textContent='';
    if(!items.length){ list.appendChild(el('div','nempty','No notifications yet')); return; }
    items.forEach(function(i){
      var a=el('a','nitem'+(i.ts>seen?' unread':'')); a.href=i.url;
      a.appendChild(el('div','ic '+i.type,ICON[i.type]||'\u2022'));
      var tx=el('div','tx'); tx.appendChild(el('b','',i.title)); tx.appendChild(el('span','',i.text)); tx.appendChild(el('small','',ago(i.ts)));
      a.appendChild(tx); list.appendChild(a);
    });
  }
  function toast(i){
    var a=el('a',''); a.href=i.url; a.appendChild(el('b','',i.title)); a.appendChild(document.createTextNode(i.text));
    toasts.appendChild(a); setTimeout(function(){a.remove();},7000);
    if(window.Notification && Notification.permission==='granted' && document.hidden){ try{ new Notification(i.title,{body:i.text}); }catch(e){} }
  }
  function load(){
    fetch('api/notifications.php',{credentials:'same-origin'}).then(function(r){ if(r.status===401){return null;} return r.json(); }).then(function(d){
      if(!d||!d.success) return;
      items=d.items;
      if(known!==null){
        var fresh=items.filter(function(i){return !known[i.id] && i.ts>seen;});
        fresh.slice(0,3).forEach(toast);
        if(fresh.length){ bell.classList.remove('ring'); void bell.offsetWidth; bell.classList.add('ring'); }
      }
      known={}; items.forEach(function(i){known[i.id]=1;});
      render(d.counts);
    }).catch(function(){});
  }
  bell.onclick=function(e){ e.stopPropagation(); panel.classList.toggle('open');
    if(panel.classList.contains('open') && window.Notification && Notification.permission==='default'){ try{Notification.requestPermission();}catch(x){} } };
  panel.onclick=function(e){e.stopPropagation();};
  document.addEventListener('click',function(){panel.classList.remove('open');});
  panel.querySelector('#nRead').onclick=function(){ seen=Math.floor(Date.now()/1000)+1; localStorage.setItem(SEEN,String(seen)); render({enquiries:+(panel.querySelector('#nSum a').textContent)||0,admissions:0}); load(); };
  load(); setInterval(load,30000);
})();
