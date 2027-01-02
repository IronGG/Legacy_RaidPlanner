(() => {
  const panel = document.querySelector('[data-bunny-module]');
  if (!panel) return;

  for (const button of panel.querySelectorAll("[data-bot-open]")) {
    button.addEventListener("click", () => document.getElementById(button.dataset.botOpen)?.showModal());
  }
  for (const button of panel.querySelectorAll("[data-bot-close]")) {
    button.addEventListener("click", () => button.closest("dialog")?.close());
  }
  const settings = document.getElementById("integration-settings");
  for (const field of settings?.querySelectorAll("dialog input, dialog textarea") || []) {
    field.addEventListener("invalid", () => { const dialog = field.closest("dialog"); if (!dialog.open) dialog.showModal(); });
  }
  // Les actions sensibles qui ont déjà une confirmation obligatoire la conservent.
  const actions = {
    send_dm: 'Envoyer le MP à ce membre ?',
    publish_integration: 'Publier ou actualiser le message permanent sur Discord ?',
    remove_integration: 'Retirer le message permanent de Discord ?',
    register_commands: 'Synchroniser la sélection enregistrée avec Discord ?',
    post: 'Publier cette annonce sur Discord ?',
  };
  for (const button of panel.querySelectorAll('button[name=action]')) {
    if (!button.form || !Object.hasOwn(actions, button.value) || button.dataset.confirm || button.form.dataset.confirm) continue;
    if (button.form.querySelector('input[type=checkbox][required][name=confirm]')) continue;
    button.dataset.confirm = actions[button.value];
  }
})();
