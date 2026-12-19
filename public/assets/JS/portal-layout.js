{
  const form = document.querySelector('[data-layout-editor]');
  const grid = form.querySelector('[data-placement]');
  const status = form.querySelector('[data-placement-status]');
  const labels = Object.fromEntries([...form.querySelectorAll('[data-key]')].map(el => [el.dataset.key, el.textContent]));
  let state = JSON.parse(form.elements.layout.value);
  let selected = null;
  let dragging = null;
  const maxRows = 16;

  function fits([x, y, width, height], blocks, key, columns = state.columns) {
    return x + width <= columns + 1 && y + height <= maxRows + 1 &&
      Object.entries(blocks).every(([other, [a, b, w, h]]) =>
        other === key || x + width <= a || a + w <= x || y + height <= b || b + h <= y);
  }

  function move(key, x, y, size = state.blocks[key].slice(2)) {
    const next = [x, y, ...size];
    if (!fits(next, state.blocks, key)) {
      status.textContent = 'Cette position manque de place. Choisis une autre case ou une taille plus petite.';
      render();
      return;
    }
    state.blocks[key] = next;
    status.textContent = labels[key] + ' placé en colonne ' + x + ', ligne ' + y + '.';
    render(key);
  }

  function addResizeGrip(tile, key) {
    const grip = document.createElement('span');
    grip.className = 'portal-resize-grip';
    grip.textContent = '◢';
    grip.setAttribute('aria-hidden', 'true');
    grip.title = 'Redimensionner';
    grip.addEventListener('pointerdown', event => {
      if (event.button !== 0) return;
      event.preventDefault();
      grip.setPointerCapture(event.pointerId);
      tile.draggable = false;
      const start = event;
      const [x, y, width, height] = state.blocks[key];
      const gap = parseFloat(getComputedStyle(grid).columnGap);
      const stepX = (grid.clientWidth + gap) / state.columns;
      const stepY = parseFloat(getComputedStyle(grid).gridAutoRows) + gap;
      let size = [width, height];
      grip.onpointermove = pointer => {
        const w = Math.max(1, Math.min(2, state.columns - x + 1, width + Math.round((pointer.clientX - start.clientX) / stepX)));
        const h = Math.max(1, Math.min(2, maxRows + 1 - y, height + Math.round((pointer.clientY - start.clientY) / stepY)));
        size = [w, h];
        const allowed = fits([x, y, ...size], state.blocks, key);
        tile.classList.toggle('portal-width-2', allowed && w === 2);
        tile.classList.toggle('portal-height-2', allowed && h === 2);
        if (!allowed) {
          tile.classList.toggle('portal-width-2', width === 2);
          tile.classList.toggle('portal-height-2', height === 2);
        }
      };
      grip.onpointerup = () => {
        selected = key;
        move(key, x, y, size);
      };
      grip.onpointercancel = () => render(key);
    });
    tile.append(grip);
  }

  function render(focusKey) {
    const entries = Object.entries(state.blocks);
    const rows = Math.min(maxRows, Math.max(...entries.map(([, [, y, , h]]) => y + h)));
    grid.className = 'portal-placement-grid portal-layout-' + state.columns;
    grid.replaceChildren();
    for (let y = 1; y <= rows; y++) {
      for (let x = 1; x <= state.columns; x++) {
        const occupied = entries.some(([, [a, b, w, h]]) => a <= x && x < a + w && b <= y && y < b + h);
        if (occupied) continue;
        const cell = document.createElement('button');
        cell.type = 'button';
        cell.className = 'portal-drop-cell portal-col-' + x + ' portal-row-' + y;
        cell.dataset.column = x;
        cell.dataset.row = y;
        cell.textContent = '+';
        cell.setAttribute('aria-label', 'Placer en colonne ' + x + ', ligne ' + y);
        cell.disabled = !selected;
        grid.append(cell);
      }
    }
    for (const [key, [x, y, w, h]] of entries.sort((a, b) => a[1][1] - b[1][1] || a[1][0] - b[1][0])) {
      const tile = document.createElement('button');
      tile.type = 'button';
      tile.className = 'portal-placement-tile portal-col-' + x + ' portal-row-' + y + ' portal-width-' + w + ' portal-height-' + h;
      tile.dataset.tile = key;
      tile.draggable = true;
      tile.setAttribute('aria-pressed', String(key === selected));
      tile.textContent = labels[key] + ' · ' + w + '×' + h;
      addResizeGrip(tile, key);
      grid.append(tile);
      if (key === focusKey) tile.focus();
    }
    form.elements.size.disabled = !selected;
    if (selected) form.elements.size.value = state.blocks[selected].slice(2).join('x');
    form.elements.layout.value = JSON.stringify(state);
  }

  grid.addEventListener('click', event => {
    if (event.target.closest('.portal-resize-grip')) return;
    const tile = event.target.closest('[data-tile]');
    const cell = event.target.closest('[data-column]');
    if (tile) {
      selected = tile.dataset.tile;
      render(selected);
    } else if (cell && selected) {
      move(selected, Number(cell.dataset.column), Number(cell.dataset.row));
    }
  });
  grid.addEventListener('dragstart', event => {
    dragging = event.target.closest('[data-tile]')?.dataset.tile;
    if (!dragging) return;
    event.dataTransfer.setData('text/plain', dragging);
    event.dataTransfer.effectAllowed = 'move';
    for (const cell of grid.querySelectorAll('[data-column]')) cell.disabled = false;
  });
  grid.addEventListener('dragover', event => {
    if (dragging && event.target.closest('[data-column]')) event.preventDefault();
  });
  grid.addEventListener('drop', event => {
    const cell = event.target.closest('[data-column]');
    if (!dragging || !cell) return;
    event.preventDefault();
    selected = dragging;
    dragging = null;
    move(selected, Number(cell.dataset.column), Number(cell.dataset.row));
  });
  grid.addEventListener('dragend', () => {
    dragging = null;
    for (const cell of grid.querySelectorAll('[data-column]')) cell.disabled = !selected;
  });
  form.elements.size.addEventListener('change', () => {
    const [x, y] = state.blocks[selected];
    move(selected, x, y, form.elements.size.value.split('x').map(Number));
  });
  form.elements.columns.addEventListener('change', () => {
    const columns = Number(form.elements.columns.value);
    const blocks = {};
    for (const [key, [x, y, w, h]] of Object.entries(state.blocks).sort((a, b) => a[1][1] - b[1][1] || a[1][0] - b[1][0])) {
      const size = [Math.min(w, columns), h];
      let candidate = [x, y, ...size];
      if (!fits(candidate, blocks, key, columns)) {
        const positions = Array.from({length: maxRows * columns}, (_, i) => [i % columns + 1, Math.floor(i / columns) + 1, ...size]);
        candidate = positions.find(position => fits(position, blocks, key, columns));
      }
      if (!candidate) {
        status.textContent = 'Les blocs dépassent la grille. Réduis leur taille avant de changer le nombre de colonnes.';
        form.elements.columns.value = state.columns;
        return;
      }
      blocks[key] = candidate;
    }
    state = {columns, blocks};
    status.textContent = 'Grille mise à jour.';
    render();
  });
  form.querySelector('[data-placement-save]').disabled = false;
  render();
}
