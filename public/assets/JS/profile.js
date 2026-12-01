;(() => {
 document.querySelectorAll('[data-hero-edit]').forEach(b=>b.addEventListener('click',()=>{const p=document.getElementById(b.dataset.heroEdit);if(p)p.hidden=!p.hidden;}));
 document.querySelectorAll('.hero-portrait').forEach(img=>{const fail=()=>{img.hidden=true;};img.addEventListener('error',fail);if(img.complete&&!img.naturalWidth)fail();});
})();

;(() => {
 document.querySelectorAll('[data-role-autosave]').forEach(el=>el.addEventListener('change',()=>{if(el.value)el.form.requestSubmit();}));
 document.querySelectorAll('.hero-class-official').forEach(img=>{const fail=()=>{img.hidden=true;};img.addEventListener('error',fail);if(img.complete&&!img.naturalWidth)fail();});
})();


// fenêtres natives, fermeture clavier et retour du focus.
;(() => {
 document.querySelectorAll('[data-account-open]').forEach(button => {
  const dialog = document.getElementById(button.dataset.accountOpen);
  if (!dialog) return;
  button.addEventListener('click', () => { if (!dialog.open) dialog.showModal(); });
  dialog.addEventListener('close', () => button.focus());
 });
 document.querySelectorAll('[data-account-close]').forEach(button => {
  button.addEventListener('click', () => button.closest('dialog').close());
 });
})();

if (location.hash === "#account-delete") { const d = document.getElementById("account-delete"); if (d && !d.open) d.showModal(); }

;(() => {
 const dialog = document.getElementById('account-password');
 if (!dialog) return;
 if (dialog.hasAttribute('data-password-result') && !dialog.open) dialog.showModal();
 const form = dialog.querySelector('[data-password-form]');
 const button = form?.querySelector('button[type="submit"]');
 if (!form || !button) return;
 form.addEventListener('submit', event => {
  if (button.disabled) { event.preventDefault(); return; }
  button.disabled = true;
  button.textContent = 'Modification en cours…';
 });
 window.addEventListener('pageshow', () => {
  button.disabled = false;
  button.textContent = 'Changer le mot de passe';
 });
})();
