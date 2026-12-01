export function initToast() {
  const toast = document.querySelector('.toast');
  let toastTimer = null;

  function say(msg, ok) {
    if (!toast) return;
    toast.textContent = msg;
    toast.className = 'toast ' + (ok ? 'toast-ok' : 'toast-error');
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toast.hidden = true; }, 4500);
  }
return say;
}
