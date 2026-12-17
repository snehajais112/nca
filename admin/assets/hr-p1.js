/* HR Phase 1 (joining forms, interns, probation): conditional fields, input normalising and client-side validation.
   Server-side validation is authoritative; this only gives faster feedback. No dependencies. */
(function(){
  'use strict';
  // --- show / hide blocks: <div class="showif" data-src="field_id" data-val="Experienced">
  document.querySelectorAll('.showif').forEach(function(box){
    var src=document.getElementById(box.getAttribute('data-src')); if(!src) return;
    var want=box.getAttribute('data-val');
    var apply=function(){ box.style.display = (src.value===want) ? '' : 'none'; };
    src.addEventListener('change',apply); apply();
  });
  // --- normalise as the user types
  function on(id,fn){ var el=document.getElementById(id); if(el) el.addEventListener('input',function(){ fn(el); }); }
  on('f_pan_no',function(el){ el.value=el.value.toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,10); });
  on('f_bank_ifsc',function(el){ el.value=el.value.toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,11); });
  on('f_aadhaar_no',function(el){ el.value=el.value.replace(/[^\d ]/g,'').slice(0,14); });
  ['f_pincode','f_edu_passing_year','f_bank_account','f_uan_no','f_esi_no'].forEach(function(id){ on(id,function(el){ el.value=el.value.replace(/\D/g,''); }); });
  // --- file size check before upload (the server checks again)
  document.addEventListener('change',function(ev){
    var t=ev.target; if(!t.matches||!t.matches('input[type=file][data-maxmb]')||!t.files||!t.files[0]) return;
    var max=parseFloat(t.getAttribute('data-maxmb'))*1048576;
    if(t.files[0].size>max){ window.alert('This file is larger than '+t.getAttribute('data-maxmb')+' MB. Please choose a smaller file.'); t.value=''; }
  });
  // --- date pairs: end date cannot be before start date (intern forms)
  var s=document.getElementById('f_start_date'), e=document.getElementById('f_end_date');
  if(s&&e){ var sync=function(){ if(s.value) e.min=s.value; }; s.addEventListener('change',sync); sync(); }
  // --- first invalid field is focused with a readable message (HTML5 validation does the rest)
  document.querySelectorAll('form.jf,form.pf').forEach(function(f){
    f.addEventListener('invalid',function(ev){ ev.target.classList.add('bad'); },true);
    f.addEventListener('input',function(ev){ ev.target.classList.remove('bad'); });
  });
})();
