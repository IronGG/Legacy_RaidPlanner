for (const form of document.querySelectorAll('[data-portal-autosave]')) {
  form.querySelector('[role="switch"]').addEventListener('change', () => form.requestSubmit());
}

for (const form of document.querySelectorAll('[data-media-preview]')) {
  const select = form.elements.media_file;
  const preview = form.querySelector('[data-selected-preview]');
  const error = form.querySelector('[data-preview-error]');

  preview.addEventListener('error', () => {
    if (select.value) {
      preview.hidden = true;
      error.hidden = false;
    }
  });

  select.addEventListener('change', () => {
    error.hidden = true;
    preview.hidden = !select.value;
    if (select.value) {
      const query = new URLSearchParams({ preview: '1', kind: form.dataset.mediaPreview, file: select.value });
      preview.src = 'portal_media.php?' + query;
    } else {
      preview.removeAttribute('src');
    }
    if (preview instanceof HTMLAudioElement) {
      preview.load();
    }
  });
}
for (const trigger of document.querySelectorAll('[data-portal-edit]')) {
  const dialog = document.getElementById(trigger.dataset.portalEdit);
  if (!dialog || typeof dialog.showModal !== 'function') continue;
  const close = dialog.querySelector('[data-portal-close]');
  trigger.addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || dialog.open) return;
    event.preventDefault();
    dialog.showModal();
  });
  close.addEventListener('click', (event) => {
    if (!dialog.matches(':modal')) return;
    event.preventDefault();
    dialog.close();
  });
  dialog.addEventListener('close', () => {
    if (dialog.hasAttribute('data-portal-return')) {
      window.location.assign(close.href);
      return;
    }
    if (new URL(window.location.href).searchParams.has('edit')) {
      history.replaceState(history.state, '', close.href);
    }
    trigger.focus();
  });
  if (dialog.open) {
    dialog.removeAttribute('open');
    dialog.showModal();
  }
}
