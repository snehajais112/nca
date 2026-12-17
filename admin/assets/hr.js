/* HR module helpers: three-dot menus, confirm dialogs, loading state, dependent dropdowns, live salary maths */
(function(){
  'use strict';
  // --- three-dot menus (position:fixed so the scrolling table never clips them)
  var openMenu=null;
  function closeMenu(){ if(openMenu){ openMenu.classList.remove('open'); openMenu=null; } }
  document.addEventListener('click',function(ev){
    var kb=ev.target.closest&&ev.target.closest('.kb');
    if(kb){
      var m=kb.parentNode.querySelector('.km');
      if(openMenu===m){ closeMenu(); return; }
      closeMenu(); m.classList.add('open'); openMenu=m;
      var r=kb.getBoundingClientRect(), w=m.offsetWidth, h=m.offsetHeight;
      var left=Math.min(Math.max(8,r.right-w),window.innerWidth-w-8);
      var top=r.bottom+4; if(top+h>window.innerHeight-8) top=Math.max(8,r.top-h-4);
      m.style.left=left+'px'; m.style.top=top+'px'; return;
    }
    if(!(ev.target.closest&&ev.target.closest('.km'))) closeMenu();
  });
  window.addEventListener('scroll',closeMenu,true); window.addEventListener('resize',closeMenu);
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') closeMenu(); });

  // --- confirm dialogs + loading state on submit
  document.addEventListener('submit',function(ev){
    var f=ev.target;
    var msg=f.getAttribute&&f.getAttribute('data-confirm');
    if(msg && !window.confirm(msg)){ ev.preventDefault(); return; }
    if(f.hasAttribute('data-nowait')) return;
    var b=f.querySelector('button[type=submit]:not([data-nowait])');
    if(b && !f.closest('.km')){ setTimeout(function(){ b.disabled=true; b.setAttribute('data-t',b.textContent); b.textContent='Please wait\u2026'; },0); }
  });
  window.addEventListener('pageshow',function(){ document.querySelectorAll('button[data-t]').forEach(function(b){ b.disabled=false; b.textContent=b.getAttribute('data-t'); b.removeAttribute('data-t'); }); });

  // --- designation dropdown follows the chosen department (options carry data-dept)
  var dep=document.getElementById('f_department_id'), des=document.getElementById('f_designation_id');
  if(dep&&des){
    var all=[].slice.call(des.options);
    var apply=function(){
      var d=dep.value, cur=des.value;
      all.forEach(function(o){ if(!o.value) return; var ok=(!d||!o.getAttribute('data-dept')||o.getAttribute('data-dept')===d); o.hidden=!ok; o.disabled=!ok; });
      if(des.selectedOptions[0]&&des.selectedOptions[0].disabled) des.value='';
    };
    dep.addEventListener('change',apply); apply();
  }

  // --- live totals: <form data-calc="employee|payroll">
  function v(f,n){ var e=f.elements[n]; var x=e?parseFloat(String(e.value).replace(/,/g,'')):0; return isNaN(x)?0:x; }
  function money(x){ return x.toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}); }
  document.querySelectorAll('form[data-calc]').forEach(function(f){
    var kind=f.getAttribute('data-calc');
    var upd=function(){
      var g,n;
      if(kind==='employee'){ g=v(f,'basic_salary')+v(f,'allowances'); n=g-v(f,'deductions'); }
      else { g=v(f,'basic_salary')+v(f,'allowances')+v(f,'bonus')+v(f,'overtime'); n=g-v(f,'deductions')-v(f,'advance'); }
      var G=f.querySelector('[data-gross]'), N=f.querySelector('[data-net]');
      if(G) G.textContent=money(g); if(N){ N.textContent=money(n); N.style.color=n<0?'#b91c1c':''; }
    };
    f.addEventListener('input',upd); upd();
  });

  // --- probation block: show/hide the dates and auto-calculate the end date (start + months)
  var pa=document.getElementById('f_probation_applicable');
  if(pa){
    var pm=document.getElementById('f_probation_months'), ps=document.getElementById('f_probation_start_date'),
        pe=document.getElementById('f_probation_end_date'), jd=document.getElementById('f_joining_date'), auto=!pe.value;
    var boxes=[].slice.call(document.querySelectorAll('[data-probation] .pb'));
    var show=function(){ var on=pa.value==='1'; boxes.forEach(function(b){ b.style.display=on?'':'none'; }); if(on&&!ps.value&&jd&&jd.value) ps.value=jd.value; calc(); };
    var calc=function(){
      if(pa.value!=='1'||!auto||!ps.value||!pm.value) return;
      var p=ps.value.split('-'), n=parseInt(pm.value,10); if(p.length!==3||isNaN(n)) return;
      var y=+p[0], m=+p[1]-1+n, d=+p[2]; y+=Math.floor(m/12); m=((m%12)+12)%12;
      var last=new Date(y,m+1,0).getDate(); if(d>last) d=last;
      pe.value=y+'-'+('0'+(m+1)).slice(-2)+'-'+('0'+d).slice(-2);
    };
    pa.addEventListener('change',show); pm.addEventListener('input',calc); ps.addEventListener('change',calc);
    pe.addEventListener('input',function(){ auto=false; });
    show();
  }
})();
