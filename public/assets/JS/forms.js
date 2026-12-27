export function initForms({board,unpick,post},initConfirm) {
  // Une seule carte sélectionnée, avec possibilité de la décocher.
  document.addEventListener('change', ev => {
    const input = ev.target;
    if (!input.matches('.room-character-choice input[type="checkbox"]') || !input.checked) return;
    input.closest('.room-character-grid').querySelectorAll('input[type="checkbox"]').forEach(other => {
      if (other !== input) other.checked = false;
    });
  });
  // Formulaire de salle : les champs propres au raid disparaissent pour un donjon
  function syncKind(form) {
    const k = form.querySelector('input[name="kind"]:checked');
    const donjon = !!k && k.value === 'donjon';
    const abyss = !!k && k.value === 'abyss';
    if (form.matches('.room-form')) form.dataset.kind = abyss ? 'abyss' : donjon ? 'donjon' : 'raid';
    form.querySelectorAll('[data-donjon-only]').forEach(el => { el.hidden = !donjon; el.querySelectorAll('input').forEach(input => { input.disabled = !donjon; }); });
    form.querySelectorAll('[data-abyss-only]').forEach(el => { el.hidden = !abyss; el.querySelectorAll('input,select').forEach(input => { input.disabled = !abyss; }); });
    form.querySelectorAll('[data-raid-only]').forEach(function (el) { el.hidden = donjon || abyss; });
    form.querySelectorAll('[data-non-abyss]').forEach(el => { el.hidden = abyss; el.querySelector('input').disabled = abyss; });
  }
  document.querySelectorAll('form').forEach(function (f) { if (f.querySelector('input[name="kind"]')) syncKind(f); });
  document.addEventListener('change', function (ev) {
    if (ev.target.name === 'kind' && ev.target.form) syncKind(ev.target.form);
  });
  function syncRaid(form, initial=false) {
    const raid=form.querySelector('[data-room-raid]');
    if (!raid) return;
    const mode=form.querySelector('#f-difficulty');
    const selected=initial?mode.dataset.selected:'';
    const modes=JSON.parse(raid.selectedOptions[0]?.dataset.modes || '{}');
    mode.replaceChildren(new Option(Object.keys(modes).length?'Choisir une difficulté':'Sans difficulté spécifique',''));
    const count = Number(raid.selectedOptions[0]?.dataset.troops || 0);
    const title = form.querySelector('[data-composition-title]');
    const rows = form.querySelector('[data-composition-rows]');
    if (title && rows) {
      title.textContent = count ? `${count} troupe${count > 1 ? 's' : ''} · ${count * 5} joueurs` : 'Choisis un raid pour afficher sa composition.';
      rows.replaceChildren();
      for (let i = 0; i < count; i++) {
        const row = document.createElement('div'); row.className = 'raid-composition-row';
        const label = document.createElement('span'); label.textContent = `Troupe ${i + 1}`; row.append(label);
        const data = rows.closest('[data-composition]').dataset;
        const roles = JSON.parse(data.roleIcons);
        const savedRoles = JSON.parse(data.savedRoles || '[]');
        const groupRoles = Number(data.savedRaid) === Number(raid.value) && savedRoles.length ? savedRoles.slice(i*5,i*5+5) : roles;
        for (const role of groupRoles) {
          const slot = document.createElement('span'); slot.className = `raid-composition-slot ${role.css}`;
          if (role.url) { const img = document.createElement('img'); img.src = role.url; img.alt = ''; slot.append(img); } else { slot.textContent = role.label; }
          slot.title = role.label; slot.setAttribute('aria-label',role.label); row.append(slot);
        }
        rows.append(row);
      }
    }
    Object.entries(modes).forEach(([id,label])=>mode.add(new Option(label,id,false,id===selected)));
  }
  document.querySelectorAll('form').forEach(f=>syncRaid(f,true));
  document.addEventListener('change',ev=>{if(ev.target.matches('[data-room-raid]')) syncRaid(ev.target.form);});
  function syncDungeon(form, initial=false) {
    const section=form.querySelector('[data-dungeon-create]');
    if (!section) return;
    const active=form.querySelector('[name="kind"]:checked')?.value==='donjon';
    const source=section.querySelector('[name="dungeon_source"]:checked')?.value;
    const free=source==='free', keep=source==='keep';
    const saved=section.querySelector('[data-dungeon-keep]');
    if(saved) saved.hidden=!keep;
    section.hidden=!active;
    const composition=form.querySelector('[data-dungeon-composition-section]');
    composition.hidden=!active;
    const catalogue=section.querySelector('[data-dungeon-catalogue]'), custom=section.querySelector('[data-dungeon-free]');
    catalogue.hidden=free||keep; custom.hidden=!free;
    section.querySelectorAll('input,select').forEach(el=>{el.disabled=!active || ((free||keep) && catalogue.contains(el)) || (!free && custom.contains(el));});
    const dungeon=section.querySelector('#d-dungeon'), mode=section.querySelector('#d-mode');
    if(dungeon.selectedOptions[0]?.hidden || dungeon.selectedOptions[0]?.disabled) dungeon.value='0';
    const selected=initial?mode.dataset.selected:mode.value;
    const modes=JSON.parse(dungeon.selectedOptions[0]?.dataset.modes||'{}');
    mode.replaceChildren(new Option(Object.keys(modes).length?'Choisir une difficulté':'Sans difficulté spécifique',''));
    Object.entries(modes).forEach(([id,label])=>mode.add(new Option(label,id,false,id===selected)));
    const count=keep?Math.ceil(Number(saved?.dataset.capacity||0)/5):free?Number(section.querySelector('#d-groups').value):Number(dungeon.selectedOptions[0]?.dataset.groups||0);
    composition.querySelector('[data-dungeon-title]').textContent=count?`${count} groupe(s) · ${keep?Number(saved?.dataset.capacity||0):count*5} joueurs`:'Choisis un donjon pour afficher sa composition.';
    const rows=composition.querySelector('[data-dungeon-rows]'); rows.replaceChildren();
    const data=composition.querySelector('[data-dungeon-composition]').dataset;
    const roles=JSON.parse(data.roleIcons);
    const savedRoles=JSON.parse(data.savedRoles||'[]');
    for(let i=0;i<count;i++) {
      const row=document.createElement('div'); row.className='raid-composition-row';
      const label=document.createElement('span'); label.textContent=`Groupe ${i+1}`; row.append(label);
      for(const role of (keep?savedRoles.slice(i*5,i*5+5):roles)) {
        const slot=document.createElement('span'); slot.className=`raid-composition-slot ${role.css}`; slot.title=role.label;
        if(role.url){const img=document.createElement('img'); img.src=role.url; img.alt=role.label; slot.append(img);} else slot.textContent=role.label;
        row.append(slot);
      } rows.append(row);
    }
  }
  document.querySelectorAll('.room-form').forEach(f=>syncDungeon(f,true));
  document.addEventListener('change',ev=>{if(ev.target.form && (ev.target.name==='kind' || ev.target.closest('[data-dungeon-create]'))) syncDungeon(ev.target.form);});
  function syncAbyssRole(select) {
    const slot = select.closest('.abyss-role-slot');
    const roles = JSON.parse(select.closest('[data-abyss-composition]').dataset.roleIcons);
    const role = roles.find(r => r.label === select.value);
    const visual = slot.querySelector('.abyss-role-visual');
    visual.replaceChildren();
    visual.className = 'abyss-role-visual' + (role ? ' ' + role.css : '');
    if (role?.url) {
      const img = document.createElement('img');
      img.src = role.url; img.alt = ''; visual.append(img);
    } else {
      visual.textContent = role ? role.label.slice(0, 2) : '♙';
    }
    select.title = role?.label || 'Libre';
  }
  document.querySelectorAll('.abyss-role-slot select').forEach(syncAbyssRole);
  document.addEventListener('change', ev => {
    if (ev.target.matches('.abyss-role-slot select')) syncAbyssRole(ev.target);
  });
initConfirm();
  // Formulaires marqués data-ajax : envoyés sans recharger la page (après la confirmation ci-dessus)
  document.addEventListener('submit', function (ev) {
    const f = ev.target;
    if (ev.defaultPrevented || !board || !f.matches('form[data-ajax]') || !board.contains(f)) return;
    ev.preventDefault();
    const fd = new FormData(f);
    if (ev.submitter && ev.submitter.name) fd.append(ev.submitter.name, ev.submitter.value);
    const d = f.closest('details');
    if (d) d.open = false;
    unpick();
    post(fd);
  });
}
