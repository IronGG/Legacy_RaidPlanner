document.querySelectorAll('[data-member-raid-view]').forEach(select => {
    select.addEventListener('change', () => select.form.requestSubmit());
});
