export function initPlacement(state,say) {
  const board = document.querySelector('.room[data-action], .war[data-action]');
  const isWar = !!board && board.classList.contains('war');
  const SLOT = isWar ? '[data-slot]' : '[data-pos]';            // une place
  const POOL = isWar ? '[data-pool-drop]' : '[data-reserve-drop]'; // « À placer » (war) ou la réserve (salle)
  const TARGET = SLOT + ', ' + POOL;
  function unpick() {
    if (state.picked) state.picked.classList.remove('is-picked');
    state.picked = null;
    if (board) board.classList.remove('picking');
  }

  function pick(el) {
    unpick();
    state.picked = el;
    el.classList.add('is-picked');
    board.classList.add('picking');
  }

  async function post(fd) {
    try {
      const r = await fetch(board.dataset.action, {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' }
      });
      const j = await r.json();
      say(j.message, j.ok);
    } catch (e) {
      say("Le changement n'a pas pu être enregistré. Vérifie ta connexion.", false);
    }
    if (state.refreshNow) state.refreshNow();
  }

  function send(fields) {
    const fd = new FormData();
    fd.append('_csrf', board.dataset.csrf);
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    unpick();
    return post(fd);
  }

  function isPlaced(el) { return el.matches(SLOT); }

  function moveTo(memberEl, target) {
    const id = memberEl.dataset.member;
    if (target.matches(SLOT)) {
      if (target === memberEl) return unpick();
      return send(isWar ? { action: 'place', member_id: id, group_id: target.dataset.group, slot: target.dataset.slot }
                        : { action: 'place', member_id: id, position: target.dataset.pos });
    }
    if (target.matches(POOL) && isPlaced(memberEl)) {
      return send(isWar ? { action: 'unplace', member_id: id } : { action: 'move', to: 'reserve', member_id: id });
    }
    unpick();
  }

  if (board) {
    board.addEventListener('click', function (ev) {
      if (ev.target.closest('button, a, input, select, textarea, summary, details, form')) return;
      const member = ev.target.closest('[data-member]');
      const target = ev.target.closest(TARGET);
      if (state.picked) {
        if (member === state.picked) return unpick();
        if (target && target.matches(SLOT)) return moveTo(state.picked, target);
        if (target && target.matches(POOL) && isPlaced(state.picked)) return moveTo(state.picked, target);
        if (member) return pick(member);
        return unpick();
      }
      if (member) pick(member);
    });

    board.addEventListener('dragstart', function (ev) {
      const m = ev.target.closest && ev.target.closest('[data-member]');
      if (!m) return;
      state.dragging = true;
      pick(m);
      ev.dataTransfer.effectAllowed = 'move';
      ev.dataTransfer.setData('text/plain', m.dataset.member);
    });
    board.addEventListener('dragover', function (ev) {
      if (!state.dragging) return;
      const t = ev.target.closest(TARGET);
      board.querySelectorAll('.drop-hover').forEach(function (el) { if (el !== t) el.classList.remove('drop-hover'); });
      if (!t) return;
      ev.preventDefault();
      ev.dataTransfer.dropEffect = 'move';
      t.classList.add('drop-hover');
    });
    board.addEventListener('drop', function (ev) {
      const t = ev.target.closest(TARGET);
      if (!state.dragging || !t || !state.picked) return;
      ev.preventDefault();
      state.dragging = false;
      t.classList.remove('drop-hover');
      moveTo(state.picked, t);
    });
    board.addEventListener('dragend', function () {
      state.dragging = false;
      board.classList.remove('drop-out');
      board.querySelectorAll('.drop-hover').forEach(function (el) { el.classList.remove('drop-hover'); });
      if (state.picked) unpick();
    });

    // War : un joueur placé lâché n'importe où hors des places (marges, en-têtes, autre partie de la page)
    // sort de sa troupe et repasse dans « À placer ».
    if (isWar) {
      const outside = function (ev) {
        const el = ev.target instanceof Element ? ev.target : null;
        return state.dragging && state.picked && isPlaced(state.picked) && !(el && el.closest(TARGET));
      };
      document.addEventListener('dragover', function (ev) {
        if (!outside(ev)) { board.classList.remove('drop-out'); return; }
        ev.preventDefault();
        ev.dataTransfer.dropEffect = 'move';
        board.classList.add('drop-out');
      });
      document.addEventListener('drop', function (ev) {
        if (!outside(ev)) return;
        ev.preventDefault();
        state.dragging = false;
        board.classList.remove('drop-out');
        send({ action: 'unplace', member_id: state.picked.dataset.member });
      });
    }
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') unpick(); });
  }
return {board,unpick,post};
}
