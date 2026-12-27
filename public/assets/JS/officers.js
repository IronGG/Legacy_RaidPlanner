for (const form of document.querySelectorAll('.ra-form')) {
  const image = form.querySelector('[data-preview]');
  const file = form.elements.image;
  const existing = form.elements.existing_image;
  const remove = form.elements.remove_image;
  const original = image.getAttribute('src');

  function preview() {
    const selected = file.files[0];
    if (selected && selected.size <= 5 * 1024 * 1024 && /^image\/(jpeg|png|webp)$/.test(selected.type)) {
      const reader = new FileReader();
      reader.onload = () => {
        if (file.files[0] === selected) {
          image.src = reader.result;
          image.hidden = false;
        }
      };
      reader.readAsDataURL(selected);
      return;
    }
    const source = existing?.selectedOptions[0]?.dataset.imageUrl || (remove?.checked ? '' : original);
    image.hidden = !source;
    if (source) image.src = source;
  }
  file.addEventListener('change', () => {
    if (file.files[0]) {
      if (existing) existing.value = '';
      if (remove) remove.checked = false;
    }
    preview();
  });
  existing?.addEventListener('change', () => {
    if (existing.value) {
      file.value = '';
      if (remove) remove.checked = false;
    }
    preview();
  });
  remove?.addEventListener('change', () => {
    if (remove.checked) {
      if (existing) existing.value = '';
      file.value = '';
    }
    preview();
  });
  for(const [name,selector,fallback] of [['name','[data-preview-name]',form.dataset.previewFallback || 'Nom du raid'],['subtitle','[data-preview-subtitle]','']]) {
    const field=form.elements[name] || (name==='subtitle'?form.elements.instance_id:null);
    if(!field) continue;
    const update=()=>{form.querySelector(selector).textContent=(field.tagName==='SELECT'?(field.value?field.selectedOptions[0]?.textContent:''):field.value)||fallback;};
    field.addEventListener('input',update);field.addEventListener('change',update);
  }
  for(const list of form.querySelectorAll('[data-list]')){
    const rows=list.querySelector('[data-rows]');
    function update(){const all=[...rows.children];all.forEach((r,i)=>{r.querySelector('[data-action=up]').disabled=i===0;r.querySelector('[data-action=down]').disabled=i===all.length-1;});}
    list.addEventListener('click',event=>{const btn=event.target.closest('button[data-action]');if(!btn)return;const row=btn.closest('.ra-option');switch(btn.dataset.action){case 'add':{const r=document.createElement('div');r.className='ra-option';const input=document.createElement('input');input.name=list.dataset.list+'[]';input.maxLength=120;input.setAttribute('aria-label',list.querySelector('h3').textContent);r.append(input);if(list.dataset.list==='difficulties'){const id=document.createElement('input');id.type='hidden';id.name='difficulty_ids[]';r.append(id);if(form.elements.raid_id){const limit=document.createElement('input');limit.type='number';limit.name='clear_limits[]';limit.min=1;limit.max=999;limit.value=1;limit.required=true;limit.className='ra-clear-limit';limit.setAttribute('aria-label','Clears par semaine');r.append(limit);}}for(const [action,text,label] of [['up','↑','Monter'],['down','↓','Descendre'],['remove','×','Retirer']]){const b=document.createElement('button');b.type='button';b.dataset.action=action;b.textContent=text;b.setAttribute('aria-label',label);r.append(b);}rows.append(r);input.focus();break;}case 'up':if(row.previousElementSibling)rows.insertBefore(row,row.previousElementSibling);break;case 'down':if(row.nextElementSibling)rows.insertBefore(row.nextElementSibling,row);break;case 'remove':if(!row.querySelector('input:not([type=hidden])').value.trim()||confirm('Retirer cette option ? Les progressions déjà enregistrées seront conservées.'))row.remove();break;}update();});update();
  }
}
