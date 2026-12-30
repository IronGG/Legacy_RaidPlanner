export function initRaidRoom(state, say) {
  document.addEventListener('click', async ev => {
    const button = ev.target.closest('[data-invite-position]');
    if (!button) return;
    const dialog = button.closest('[data-live]').querySelector('.room-invite-dialog');
    const form = dialog.querySelector('form');
    const search = dialog.querySelector('[data-invite-filter]');
    const list = dialog.querySelector('[data-invite-grid]');
    const submit = form.querySelector('[type=submit]');
    const role = button.dataset.inviteRole;
    let options = [];
    const filter = () => {
      const term = search.value.toLocaleLowerCase().trim();
      const matches = options.filter(option => (!role || JSON.parse(option.dataset.roles).includes(role))
        && option.dataset.characterName.toLocaleLowerCase().includes(term));
      list.replaceChildren(...matches);
      submit.disabled = !list.querySelector('input:checked');
      dialog.querySelector('[data-invite-info]').textContent = matches.length
        ? matches.length + (matches.length === 1 ? ' personnage compatible' : ' personnages compatibles')
        : 'Aucun personnage compatible.';
    };
    list.onchange = () => { submit.disabled = !list.querySelector('input:checked'); };
    form.elements.position.value = button.dataset.invitePosition;
    form.elements.hold.value = button.dataset.inviteHold;
    dialog.querySelector('[data-seat-description]').textContent =
      'Place ' + (Number(button.dataset.invitePosition) + 1) + ' · ' + (role || 'Tous rôles');
    search.value = '';
    search.oninput = filter;
    const info = dialog.querySelector('[data-invite-info]');
    list.replaceChildren();
    info.textContent = 'Chargement des personnages compatibles…';
    submit.disabled = true;
    dialog.showModal();
    search.focus();
    const request = new AbortController();
    dialog.addEventListener('close', () => request.abort(), {once: true});
    try {
      const url = new URL(form.getAttribute('action'), document.baseURI);
      url.searchParams.set('invite_options', '1');
      const response = await fetch(url, {signal: request.signal, credentials: 'same-origin'});
      if (!response.ok || response.redirected) throw new Error();
      const template = document.createElement('template');
      template.innerHTML = await response.text();
      if (request.signal.aborted) return;
      options = [...template.content.querySelectorAll('.roster-leader-choice[data-roles]')];
      filter();
    } catch {
      if (!request.signal.aborted) info.textContent = 'Liste indisponible. Actualise la salle et réessaie.';
    }
  });
  document.addEventListener('click', ev => {
    if (ev.target.closest('[data-invite-close]')) ev.target.closest('dialog').close();
  });
  document.addEventListener('click', ev => {
    const trigger = ev.target.closest('[data-character-open]');
    if (trigger) {
      const dialog = trigger.closest('[data-live]')?.querySelector('.room-character-dialog');
      if (!dialog || dialog.open) return;
      const ids = trigger.dataset.characterIds.split(',');
      const form = dialog.querySelector('form');
      form.elements.position.value = trigger.dataset.characterOpen;
      dialog.querySelector('[data-character-context]').textContent = `Emplacement ${Number(trigger.dataset.characterOpen) + 1} · ${trigger.dataset.roleLabel}`;
      dialog.querySelector('[data-character-error]').hidden = true;
      let first = true;
      dialog.querySelectorAll('[data-character-card]').forEach(card => {
        const allowed = ids.includes(card.dataset.characterCard);
        const radio = card.querySelector('input');
        card.hidden = !allowed; radio.disabled = !allowed; radio.checked = allowed && first;
        if (allowed) first = false;
      });
      dialog.showModal();
    }
    if (ev.target.closest('[data-character-close]')) ev.target.closest('dialog')?.close();
  });
  document.addEventListener('submit', async ev => {
    const form = ev.target;
    if (!form.matches('[data-character-form]')) return;
    ev.preventDefault();
    const dialog = form.closest('dialog');
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    button.disabled = true;
    const error = form.querySelector('[data-character-error]');
    try {
      const response = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: {'X-Requested-With': 'fetch', Accept: 'application/json'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Inscription refusée.');
      dialog.close();
      say(result.message, true);
      state.refreshNow?.();
    } catch (e) {
      error.textContent = e.message || 'Impossible de confirmer l’inscription.'; error.hidden = false;
    } finally { button.disabled = false; }
  });
  document.addEventListener('click', ev => {
    const open = ev.target.closest('[data-raid-finish-open]');
    const close = ev.target.closest('[data-raid-finish-close]');
    if (open) {
      const dialog = open.closest('[data-live]')?.querySelector('.raid-finish-dialog:not(.room-character-dialog, .room-invite-dialog)');
      if (dialog && !dialog.open) dialog.showModal();
    }
    if (close) close.closest('dialog')?.close();
  });
  document.addEventListener('change', ev => {
    if (!ev.target.matches('.raid-finish-dialog input[name="cleared"]')) return;
    const participants = ev.target.closest('dialog').querySelector('[data-raid-finish-participants]');
    participants.hidden = ev.target.value !== '1';
  });
}
