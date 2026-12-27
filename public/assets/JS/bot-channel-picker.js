const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').trim().replace(/^#/, '').toLowerCase();

for (const channelPicker of document.querySelectorAll('[data-channel-picker]')) {
  const search = channelPicker.querySelector('[data-channel-search]');
  const selection = channelPicker.querySelector('[data-channel-selection]');
  const empty = channelPicker.querySelector('[data-channel-empty]');

  const options = Array.from(channelPicker.querySelectorAll('.bot-channel-option'), row => {
    const name = row.querySelector('span').textContent.trim();
    return { row, name, searchName: normalize(name), input: row.querySelector('input') };
  });

  search.closest('[data-channel-search-label]').hidden = false;
  search.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
  });
  const filterOptions = () => {
    const query = normalize(search.value);
    let matches = 0;
    for (const { row, searchName } of options) {
      row.hidden = !searchName.includes(query);
      if (!row.hidden) matches++;
    }
    empty.hidden = matches > 0;
  };
  search.addEventListener('input', filterOptions);
  channelPicker.addEventListener('invalid', () => {
    channelPicker.open = true;
    search.value = '';
    filterOptions();
  }, true);
  channelPicker.addEventListener('change', () => {
    const names = options.filter(({ input }) => input.checked).map(({ name }) => name);
    selection.textContent = names.join(', ') || selection.dataset.emptyLabel;
  });
}
