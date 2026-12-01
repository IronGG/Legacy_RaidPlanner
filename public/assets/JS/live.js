export function initLive(state,tick) {
  const POLL_MS = parseInt(document.body.dataset.poll || '4000', 10);
  // Pas de rafraîchissement pendant qu'on déplace un joueur, qu'un menu est ouvert ou qu'on tape dans un champ
  function interacting(live) {
    const f = document.activeElement;
    return state.dragging || !!state.picked || !!live.querySelector('details[open] form, dialog[open]')
      || !!(f && live.contains(f) && /^(INPUT|TEXTAREA|SELECT)$/.test(f.tagName));
  }
  const live = document.querySelector('[data-live]');
  if (live) {
    let version = String(live.dataset.version);
    let busy = false;

    async function check(force) {
      if (busy || (!force && (document.hidden || interacting(live)))) return;
      busy = true;
      try {
        const r = await fetch(live.dataset.versionUrl, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (r.status === 401) { location.reload(); return; }
        if (!r.ok) return;
        const j = await r.json();
        if (force || String(j.v) !== version) {
          const p = await fetch(live.dataset.partialUrl, { cache: 'no-store', credentials: 'same-origin' });
          if (p.redirected || p.status === 401) { location.reload(); return; }
          if (p.ok && p.headers.get('X-Legacy-Fragment') === '1' && (p.headers.get('Content-Type') || '').toLowerCase().startsWith('text/html') && !live.querySelector('dialog[open]')) {
            // Les listes dépliées (data-keep) restent dépliées après la mise à jour
            const keep = Array.from(live.querySelectorAll('details[open][data-keep]')).map(function (d) { return d.dataset.keep; });
            const html = await p.text();
            if (live.querySelector('dialog[open]')) return;
            live.innerHTML = html;
            keep.forEach(function (k) { const d = Array.from(live.querySelectorAll('details[data-keep]')).find(el => el.dataset.keep === k); if (d) d.open = true; });
            version = String(j.v);
            tick();
          }
        }
      } catch (e) {
        // réseau coupé : on réessaiera au prochain tour
      } finally {
        busy = false;
      }
    }

    state.refreshNow = function () { check(true); };
    setInterval(check, parseInt(live.dataset.poll || '', 10) || POLL_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(false); });
  }
}
