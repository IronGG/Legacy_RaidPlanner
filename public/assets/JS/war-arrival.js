// Le filtre ne change ni les réponses ni les placements.
export function initWarArrival() {
  let hour = '';
  function apply() {
    const select = document.querySelector('[data-war-hour]');
    if (!select) return;
    if (![...select.options].some(o => o.value === hour)) hour = '';
    select.value = hour;
    const pool = select.closest('.war-pool');
    let total = 0;
    pool.querySelectorAll('.war-chips').forEach(list => {
      let count = 0;
      list.querySelectorAll('[data-arrival]').forEach(card => {
        card.hidden = !!hour && (!card.dataset.arrival || card.dataset.arrival > hour);
        if (!card.hidden) count++;
      });
      list.hidden = !count;
      const heading = list.previousElementSibling;
      heading.hidden = !count;
      heading.querySelector('small').textContent = count;
      total += count;
    });
    pool.querySelector('h2 small').textContent = total;
  }
  document.addEventListener('change', event => {
    if (event.target.matches('[data-war-hour]')) { hour = event.target.value; apply(); event.target.blur(); }
  });
  const live = document.querySelector('.war[data-live]');
  if (live) new MutationObserver(apply).observe(live, {childList:true});
  apply();
}
