'use strict';
const filters = document.querySelector('[data-legion-filters]');
if (filters) {
    const search = filters.querySelector('[data-legion-search]');
    const role = filters.querySelector('[data-legion-role]');
    const clear = filters.querySelector('[data-legion-clear]');
    const count = filters.querySelector('[data-legion-count]');
    const rows = [...filters.closest('details').querySelectorAll('[data-legion-row]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('fr');
    const update = () => {
        const term = normalize(search.value.trim());
        let visible = 0;
        for (const row of rows) {
            const name = normalize(`${row.cells[0].textContent} ${row.cells[1].textContent}`);
            row.hidden = !name.includes(term) || (role.value !== '' && row.dataset.role !== role.value) || (clear.value !== '' && row.dataset.clear !== clear.value);
            if (!row.hidden) visible++;
        }
        count.textContent = `${visible} / ${rows.length}`;
    };
    search.addEventListener('input', update);
    role.addEventListener('change', update);
    clear.addEventListener('change', update);
    filters.hidden = false;
    update();
}
