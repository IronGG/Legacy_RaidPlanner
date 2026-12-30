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
  if (b.hasAttribute('data-add-member')) {
    pickerForm.reset();
    pickerForm.elements.id.value = card.dataset.id;
    pickerForm.elements.position.value = slot.dataset.position;
    targetRole = slot.dataset.openRole;
    openRoles = [...slot.closest('ol').querySelectorAll('[data-open-role]')].map(place => place.dataset.openRole);
    rosterAccounts = new Set(card.dataset.rosterAccounts.split(','));
    modeButton.hidden = openRoles.length < 2;
    setMemberMode(false);
    picker.showModal();
  }
  if(b.hasAttribute('data-remove-member')&&confirm('Retirer ce personnage du roster ?')) send('remove',card.dataset.id,slot.dataset.position);
  if(b.hasAttribute('data-move-member')) {const dest=prompt('Numéro de la place de destination :'); if(dest&&/^\d+$/.test(dest)) send('move',card.dataset.id,slot.dataset.position,dest);}
 });
 const pickerForm = picker?.querySelector('form');
 const modeButton = picker?.querySelector('[data-member-mode]');
 const memberChoices = [...(picker?.querySelectorAll('[data-member-name]') ?? [])].map(label => {
   const input = label.querySelector('input');
   return { label, input, account: input.value.split(':')[0], roles: JSON.parse(label.dataset.roles) };
 });
 const selection = picker?.querySelector('[data-member-selection]');
 const submitMember = picker?.querySelector('[data-member-submit]');
 let multiple = false;
 let targetRole = '';
 let openRoles = [];
 let rosterAccounts = new Set();

 const accepts = (role, roles) => role === '' || roles.includes(role);
 // Cinq places au maximum : essayer aussi les autres affectations en cas de conflit.
 const canPlace = (chosen, slots) => {
   if (chosen.length > slots.length) return false;
   if (!chosen.length) return true;
   const [first, ...others] = chosen;
   return slots.some((role, i) => accepts(role, first.roles)
     && canPlace(others, slots.filter((_, j) => i !== j)));
 };

 const filterMembers = () => {
   const term = norm(picker.querySelector('[data-member-search]').value);
   const classFilter = picker.querySelector('[data-member-class]').value;
   const roleFilter = picker.querySelector('[data-member-role]').value;
   const chosen = memberChoices.filter(({ input }) => input.checked);
   const chosenAccounts = new Set(chosen.map(({ account }) => account));
   let visible = 0;
   for (const { label, input, account, roles } of memberChoices) {
     const eligible = multiple ? openRoles.some(role => accepts(role, roles)) : accepts(targetRole, roles);
     label.hidden = !norm(label.dataset.memberName).includes(term)
       || (classFilter !== '' && label.dataset.class !== classFilter)
       || (roleFilter !== '' && !roles.includes(roleFilter))
       || rosterAccounts.has(account) || !eligible;
     input.disabled = multiple ? rosterAccounts.has(account) || (!input.checked && chosenAccounts.has(account)) : label.hidden;
     if (!multiple && label.hidden) input.checked = false;
     if (!label.hidden) visible++;
   }
   picker.querySelector('[data-member-count]').textContent = `${visible} personnage(s)`;
   if (!multiple) {
     submitMember.disabled = visible === 0;
     return;
   }

   const compatible = canPlace(chosen, openRoles);
   selection.textContent = `${chosen.length} sélectionné(s) · ${openRoles.length} place(s) libre(s)`;
   if (!compatible) selection.textContent += ' · Places compatibles insuffisantes.';
   else if (chosen.length < 2) selection.textContent += ' · Sélectionnez au moins deux personnages.';
   submitMember.disabled = chosen.length < 2 || !compatible;
 };

 const setMemberMode = enabled => {
   multiple = enabled;
   pickerForm.elements.action.value = multiple ? 'assign_bulk' : 'assign';
   modeButton.setAttribute('aria-pressed', String(multiple));
   picker.querySelector('[data-member-title]').textContent = multiple
     ? 'Ajouter plusieurs membres'
     : 'Ajouter un membre · ' + (targetRole || 'Sans restriction de rôle');
   for (const { input } of memberChoices) {
     input.checked = false;
     input.type = multiple ? 'checkbox' : 'radio';
     input.name = multiple ? 'characters[]' : 'character';
     input.required = !multiple;
   }
   selection.hidden = !multiple;
   submitMember.disabled = false;
   filterMembers();
 };
 modeButton?.addEventListener('click', () => setMemberMode(!multiple));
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
