// Aperçu du nom à partir des choix du catalogue et de la date locale.
const form = document.querySelector('[data-roster-planning]');
if (form) {
  const raid = form.querySelector('#rp-raid');
  const difficulty = form.querySelector('#rp-difficulty');
  const starts = form.querySelector('#rp-starts');
  const title = form.querySelector('#rp-title');
  function updateTitle() {
    const date = starts.value.split('T')[0].split('-');
    title.value = raid.value && date.length === 3 && (!difficulty.required || difficulty.value)
      ? [form.dataset.rosterName, raid.selectedOptions[0].textContent.trim(), difficulty.value ? difficulty.selectedOptions[0].textContent : 'Sans difficulté spécifique', date.reverse().join('/')].join(' - ')
      : '';
  }
  function updateModes() {
    const modes = Object.entries(JSON.parse(raid.selectedOptions[0]?.dataset.modes || '{}'));
    difficulty.replaceChildren(new Option(modes.length ? 'Choisir une difficulté' : 'Sans difficulté spécifique', ''));
    modes.forEach(([id, label]) => difficulty.add(new Option(label, id)));
    difficulty.disabled = !raid.value || !modes.length;
    difficulty.required = modes.length > 0;
    updateTitle();
  }
  raid.addEventListener('change', updateModes);
  difficulty.addEventListener('change', updateTitle);
  starts.addEventListener('input', updateTitle);
  starts.addEventListener('change', updateTitle);
  updateModes();
  difficulty.value = difficulty.dataset.initial || '';
  updateTitle();
}
