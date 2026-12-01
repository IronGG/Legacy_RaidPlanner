'use strict';
const search = document.getElementById('doc-search');
if (search) {
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLocaleLowerCase('fr');
    const categories = [...document.querySelectorAll('.doc-category')];
    function filter() {
        const query = normalize(search.value.trim()); let total = 0;
        for (const category of categories) {
            let matches = 0;
            for (const link of category.querySelectorAll('.doc-link')) {
                link.hidden = !normalize(link.dataset.search || '').includes(query);
                if (!link.hidden) matches++;
            }
            category.hidden = !matches; if (query && matches) category.open = true; total += matches;
        }
        document.getElementById('doc-count').textContent = `(${total})`;
        document.getElementById('doc-empty').hidden = total !== 0;
    }
    search.addEventListener('input', filter); filter();
}
for (const button of document.querySelectorAll('.doc-copy')) {
    button.addEventListener('click', async () => {
        const code = button.closest('.doc-code').querySelector('code');
        try { await navigator.clipboard.writeText(code.textContent); button.textContent = 'Copié !'; }
        catch { const range = document.createRange(); range.selectNodeContents(code); const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range); button.textContent = 'Sélectionné — Ctrl+C'; }
    });
}
