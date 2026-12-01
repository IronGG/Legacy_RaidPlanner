export function initCountdown(state) {
  function pad(n) { return String(n).padStart(2, '0'); }
  function fmtLeft(s) {
    if (s <= 0) return '0:00';
    if (s >= 86400) return Math.floor(s / 86400) + ' j ' + Math.floor((s % 86400) / 3600) + ' h';
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    return h ? h + ':' + pad(m) + ':' + pad(sec) : m + ':' + pad(sec);
  }

  function tick() {
    const now = Date.now() / 1000;
    document.querySelectorAll('[data-deadline]').forEach(function (el) {
      const end = Number(el.dataset.deadline), start = Number(el.dataset.start || 0);
      const left = Math.max(0, Math.round(end - now));
      const out = el.querySelector('[data-left]');
      if (out) out.textContent = fmtLeft(left);
      const bar = el.querySelector('[data-bar]');
      if (bar && start && end > start) {
        bar.style.width = Math.max(0, Math.min(100, ((end - now) / (end - start)) * 100)) + '%';
      }
      // Fin du délai : on recharge l'affichage pour passer en phase « remplacements »
      if (left === 0 && !el.dataset.expired) {
        el.dataset.expired = '1';
        if (state.refreshNow) setTimeout(state.refreshNow, 600);
      }
    });
  }
  tick();
  setInterval(tick, 1000);
return tick;
}
