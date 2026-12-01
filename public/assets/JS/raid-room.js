export function initRaidRoom(state, say) {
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
      const dialog = open.closest('[data-live]')?.querySelector('.raid-finish-dialog:not(.room-character-dialog)');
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
