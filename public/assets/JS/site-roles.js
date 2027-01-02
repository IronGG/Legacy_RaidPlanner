'use strict';
document.addEventListener('click', event => {
    const open = event.target.closest('[data-role-dialog]');
    if (open) {
        const dialog = document.getElementById(open.dataset.roleDialog);
        if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
    }
    const close = event.target.closest('[data-role-close]');
    if (close) close.closest('dialog')?.close();
});

document.addEventListener('change', event => {
    if (!event.target.matches('.site-role-dialog input[name="permissions[]"]')) return;
    const dialog = event.target.closest('dialog');
    for (const scope of [dialog, ...dialog.querySelectorAll('.site-role-group')]) {
        const counter = scope.querySelector('[data-role-count]');
        if (counter) counter.textContent = scope.querySelectorAll('input[name="permissions[]"]:checked').length;
    }
});
