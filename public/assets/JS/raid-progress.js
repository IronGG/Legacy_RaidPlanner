const slides=[...document.querySelectorAll('.raid-progression-slide')];
const tabs=[...document.querySelectorAll('[data-raid-tab]')];
let i=Math.max(0,slides.findIndex(s=>!s.hidden));
function show(n){i=n;slides.forEach((s,j)=>s.hidden=j!==i);tabs.forEach(t=>t.setAttribute('aria-pressed',String(t.dataset.raidTab===slides[i]?.dataset.raidId)));}
tabs.forEach(t=>t.addEventListener('click',()=>{const n=slides.findIndex(s=>s.dataset.raidId===t.dataset.raidTab);if(n>=0)show(n);}));
document.querySelectorAll('[data-raid-dir]').forEach(b=>{b.disabled=slides.length<2;b.addEventListener('click',()=>{if(slides.length)show((i+Number(b.dataset.raidDir)+slides.length)%slides.length);});});
show(i);

const notes=document.getElementById('f-notes');
const counter=document.querySelector('.panel-notes .char-counter');
if(notes&&counter){const update=()=>{counter.textContent=`${notes.value.length} / ${notes.maxLength}`;};notes.addEventListener('input',update);update();}

// One serialized queue per form: older requests cannot overwrite newer edits.
let pendingForms = 0;
window.addEventListener('beforeunload', e => { if (pendingForms) { e.preventDefault(); e.returnValue = ''; } });
for (const form of document.querySelectorAll('form')) {
  const kind = form.querySelector('input[name="form"]')?.value;
  if (!['availability','raid_progress'].includes(kind) || form.querySelector('fieldset.form-lock:disabled')) continue;
  const submit = form.querySelector('button[type="submit"],button.raid-progression-save');
  if (!submit) continue;
  const status = document.createElement('span');
  status.className = 'autosave-status'; status.setAttribute('role','status');
  const retry = document.createElement('button'); retry.type='button'; retry.className='btn'; retry.textContent='Réessayer'; retry.hidden=true;
  submit.before(status,retry); submit.hidden=true;
  let revision=0, saved=0, running=false, timer, dirty=false;
  function display(state, message) { status.dataset.state=state; status.textContent=message; retry.hidden=state!=='error'; }
  display('saved','✓ Enregistré');
  function mark(delay) {
    revision++; if (!dirty) {dirty=true; pendingForms++;}
    display('waiting','Modifications en attente…'); clearTimeout(timer); timer=setTimeout(save,delay);
  }
  async function save() {
    clearTimeout(timer); if(running || revision===saved) return;
    running=true; const version=revision; display('saving','Enregistrement…');
    let success=false, failure='Échec de l’enregistrement';
    try {
      const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-Legacy-Autosave':'1','Accept':'application/json'}});
      const result=await response.json();
      if(!response.ok || result.ok!==true) { if(typeof result.message==='string' && result.message) failure=result.message; throw new Error(failure); }
      saved=version; success=true;
      // Message complet quand le serveur signale autre chose (ex. inscriptions retirées après la limite de clears).
      if(saved===revision) { dirty=false; pendingForms--; display('saved',typeof result.message==='string' && /retirée/.test(result.message)?'✓ '+result.message:'✓ Enregistré'); }
    } catch { display('error',failure); }
    finally { running=false; if(success && saved!==revision) save(); }
  }
  form.addEventListener('input',e=>{if(e.target.matches('textarea')) mark(1000);});
  form.addEventListener('change',e=>{if(e.target.matches('input[type="checkbox"],input[type="radio"],.clear-stepper input,select')) mark(0);});
  form.addEventListener('submit',e=>{e.preventDefault(); if(revision===saved) mark(0); else save();});
  retry.addEventListener('click',save);
}
for (const panel of document.querySelectorAll('.personal-clears')) {
  const update=()=>{
    let done=0,total=0;
    // Clears communs (data-shared-limit) : une seule limite par personnage, partagée entre ses difficultés.
    for(const row of panel.querySelectorAll('.personal-clear-row')){
      const inputs=[...row.querySelectorAll('.clear-stepper input')];
      if(!inputs.length) continue;
      const shared=Number(row.dataset.sharedLimit)||0, sum=inputs.reduce((a,i)=>a+Number(i.value),0);
      if(shared){done+=Math.min(shared,sum);total+=shared;}
      for(const input of inputs){const n=Number(input.value), max=Number(input.max), box=input.closest('.clear-stepper'), full=shared?sum>=shared:n===max;
        if(!shared){done+=n;total+=max;}
        box.classList.toggle('is-done',full);box.querySelector('[data-clear-step="-1"]').disabled=n===0;box.querySelector('[data-clear-step="1"]').disabled=full;}
    }
    panel.querySelector('[data-clear-count]').textContent=`${done} / ${total}`;
    panel.querySelector('[data-clear-progress]').value=done;
  };
  panel.addEventListener('click',e=>{const b=e.target.closest('[data-clear-step]');if(!b||b.disabled)return;const input=b.closest('.clear-stepper').querySelector('input');if(input.closest('fieldset:disabled'))return;input.value=Math.max(0,Math.min(Number(input.max),Number(input.value)+Number(b.dataset.clearStep)));input.dispatchEvent(new Event('change',{bubbles:true}));});
  panel.addEventListener('change',update);update();
}
