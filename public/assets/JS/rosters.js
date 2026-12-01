const preview = document.querySelector('[data-roster-preview]');
if (preview) {
  const dialog = preview.querySelector('[data-roster-dialog]');
  const form = dialog?.querySelector('form');
  const deletion = preview.querySelector('[data-roster-delete-dialog]');
  const update = () => { if(form) form.querySelector('[data-roster-total]').textContent = `${Number(form.elements.troops.value)*5} places au total`; };
  const open = card => {
    form.reset();
    form.elements.action.value = card ? 'edit' : 'create';
    form.elements.id.value = card?.dataset.id || '0';
    form.elements.name.value = card?.dataset.name || '';
    if(card) { form.elements.troops.value = card.dataset.troops; form.elements.leader.value = card.dataset.leader; }
    else { const own=form.querySelector('[data-own-main]'); if(own) own.checked=true; }
    form.querySelectorAll('[data-leader-name]').forEach(el=>el.hidden=false);
    dialog.querySelector('[data-roster-title]').textContent=card?'Modifier le roster':'Créer un roster';
    update(); dialog.showModal();
  };
  document.querySelector('[data-roster-open]')?.addEventListener('click',()=>open(null));
  form?.addEventListener('input',e=>{ if(e.target.matches('[data-leader-search]')) { const term=e.target.value.toLocaleLowerCase(); form.querySelectorAll('[data-leader-name]').forEach(el=>el.hidden=!el.dataset.leaderName.toLocaleLowerCase().includes(term)); } update(); });
  preview.addEventListener('click',e=>{
    const b=e.target.closest('button'); if(!b)return;
    if(b.hasAttribute('data-close')) b.closest('dialog').close();
    if(b.dataset.rosterTab){const tab=b.dataset.rosterTab;preview.querySelectorAll('[data-roster-panel]').forEach(p=>p.hidden=p.dataset.rosterPanel!==tab);preview.querySelectorAll('.roster-tabs button').forEach(p=>p.setAttribute('aria-pressed',String(p.dataset.rosterTab===tab)));}
    const card=b.closest('[data-id]');
    if(card && b.hasAttribute('data-roster-edit')) open(card);
    if(card && b.hasAttribute('data-roster-delete')) { const f=deletion.querySelector('form'); f.reset(); f.elements.id.value=card.dataset.id; deletion.querySelector('[data-delete-name]').textContent=card.dataset.name; deletion.querySelector('[data-delete-submit]').disabled=true; deletion.showModal(); }
  });
  deletion?.querySelector('[data-delete-input]').addEventListener('input',e=>{deletion.querySelector('[data-delete-submit]').disabled=e.target.value!==deletion.querySelector('[data-delete-name]').textContent;});
}
if (preview) {
 const picker=preview.querySelector('[data-member-dialog]');
 const command=preview.querySelector('[data-slot-command]');
 const send=(action,id,position,destination='')=>{if(!command)return; for(const [k,v] of Object.entries({action,id,position,destination})) command.elements[k].value=v; command.requestSubmit();};
 preview.addEventListener('click',e=>{
  const b=e.target.closest('button'); const slot=b?.closest('[data-position]'); const card=slot?.closest('[data-id]'); if(!card)return;
  if(b.hasAttribute('data-add-member')) {const f=picker.querySelector('form'); f.reset(); f.elements.id.value=card.dataset.id; f.elements.position.value=slot.dataset.position; picker.querySelectorAll('[data-member-name]').forEach(x=>x.hidden=false); picker.showModal(); picker.dispatchEvent(new Event("input"));}
  if(b.hasAttribute('data-remove-member')&&confirm('Retirer ce personnage du roster ?')) send('remove',card.dataset.id,slot.dataset.position);
  if(b.hasAttribute('data-move-member')) {const dest=prompt('Numéro de la place de destination :'); if(dest&&/^\d+$/.test(dest)) send('move',card.dataset.id,slot.dataset.position,dest);}
 });
 const filterMembers=()=>{const term=norm(picker.querySelector('[data-member-search]').value), cls=picker.querySelector('[data-member-class]').value, role=picker.querySelector('[data-member-role]').value; let count=0; picker.querySelectorAll('[data-member-name]').forEach(x=>{x.hidden=!(norm(x.dataset.memberName).includes(term)&&(!cls||x.dataset.class===cls)&&(!role||x.dataset.role===role)); if(x.hidden) x.querySelector('input').checked=false; else count++;}); picker.querySelector('[data-member-count]').textContent=`${count} personnage(s)`;};
 const norm=v=>v.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase().trim();
 picker?.addEventListener('input',filterMembers); picker?.addEventListener('change',filterMembers);
 const filters=preview.querySelector('.roster-filters');
 const filterTeams=()=>{let count=0; const name=norm(filters.querySelector('[data-filter-name]').value), leader=norm(filters.querySelector('[data-filter-leader]').value), cap=filters.querySelector('[data-filter-capacity]').value; preview.querySelectorAll('.roster-card[data-id]').forEach(x=>{x.hidden=!(norm(x.dataset.name).includes(name)&&norm(x.dataset.filterOwner).includes(leader)&&(!cap||x.dataset.filterFull===cap)); if(!x.hidden)count++;}); preview.querySelector('[data-filter-count]').textContent=`${count} roster(s) affiché(s)`;};
 filters.addEventListener('input',filterTeams); filters.addEventListener('change',filterTeams); filters.querySelector('[data-filter-reset]').addEventListener('click',()=>{filters.querySelectorAll('input,select').forEach(x=>x.value='');filterTeams();}); filterTeams();
 let dragged=null;
 preview.addEventListener('dragstart',e=>{const s=e.target.closest('[data-position][draggable=true]');if(!s)return;dragged=s;e.dataTransfer.setData('text/plain',s.dataset.position);});
 preview.addEventListener('dragover',e=>{const s=e.target.closest('[data-position]');if(dragged&&s&&s.closest('[data-id]')===dragged.closest('[data-id]'))e.preventDefault();});
 preview.addEventListener('drop',e=>{const s=e.target.closest('[data-position]');if(!dragged||!s||s===dragged||s.closest('[data-id]')!==dragged.closest('[data-id]'))return;e.preventDefault();send('move',s.closest('[data-id]').dataset.id,dragged.dataset.position,s.dataset.position);dragged=null;});
 preview.addEventListener('dragend',()=>dragged=null);
}
