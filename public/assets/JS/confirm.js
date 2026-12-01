export function initConfirm() {
  // Confirmation avant les actions destructrices (attribut data-confirm sur le formulaire)
  document.addEventListener('submit', function (ev) {
    const btn = ev.submitter;
    const msg = (btn && btn.dataset && btn.dataset.confirm) || (ev.target.dataset ? ev.target.dataset.confirm : null);
    if (msg && !window.confirm(msg)) ev.preventDefault();
  });
}
