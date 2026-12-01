const root=document.querySelector('[data-checklist]');
if(root){let pending=0;const status=root.querySelector('[data-status]');
root.addEventListener('change',async e=>{const input=e.target;if(!input.matches('[data-task]'))return;const desired=input.checked;input.disabled=true;pending++;status.textContent='Enregistrement…';
try{const body=new URLSearchParams({_csrf:root.dataset.csrf,character_id:root.dataset.character,task_id:input.dataset.task,period:input.dataset.period,done:desired?'1':'0'});if(input.dataset.personal)body.set('personal_action','toggle');const r=await fetch('checklist.php',{method:'POST',body});if(!r.ok||!(await r.json()).ok)throw Error();input.dataset.failed='';}catch{input.checked=!desired;input.dataset.failed='1';}finally{input.disabled=false;pending--;const list=input.closest('[data-list]');const all=[...list.querySelectorAll('[data-task]')];const n=all.filter(x=>x.checked).length;list.querySelector('[data-count]').textContent=`${n}/${all.length}`;list.querySelector('progress').value=n;status.textContent=pending?'Enregistrement…':root.querySelector('[data-failed="1"]')?'Échec : réessaie ou actualise la page si le reset est passé.':'✓ Enregistré';}});
window.addEventListener('beforeunload',e=>{if(pending){e.preventDefault();e.returnValue='';}});}
document.querySelectorAll('.cl-remove').forEach(b=>b.addEventListener('click',e=>{if(!confirm('Supprimer cette activité et ses coches ?'))e.preventDefault();}));

const resets=[...document.querySelectorAll('[data-reset]')];
function updateResets(){for(const el of resets){const left=Math.max(0,Number(el.dataset.reset)-Math.floor(Date.now()/1000));const d=Math.floor(left/86400),h=Math.floor(left%86400/3600),m=Math.floor(left%3600/60),s=left%60;el.textContent=left?`Prochain reset dans ${d?d+' j ':''}${h} h ${m} min ${s} s`:'Reset atteint — actualise la page.';}}
if(resets.length){updateResets();setInterval(updateResets,1000);}
