for (const section of document.querySelectorAll('[data-portal-event-list]')) {
  const filters = section.querySelector('.portal-event-filters');
  if (!filters) continue;

  const buttons = filters.querySelectorAll('[data-event-filter]');
  const rows = section.querySelectorAll('.portal-event-row');
  const empty = section.querySelector('[data-event-empty]');

  filters.addEventListener('click', event => {
    const button = event.target.closest('[data-event-filter]');
    if (!button) return;

    const filter = button.dataset.eventFilter;
    let matches = 0;
    for (const row of rows) {
      const visible = filter === 'all' || row.dataset.kind === filter;
      row.parentElement.hidden = !visible;
      matches += Number(visible);
    }

    for (const item of buttons) item.setAttribute('aria-pressed', String(item === button));
    empty.hidden = matches !== 0;
  });

  filters.hidden = false;
}
