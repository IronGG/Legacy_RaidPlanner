const welcome = document.querySelector('[data-journal-welcome]');
if (welcome && typeof welcome.showModal === 'function') welcome.showModal();
const player = document.querySelector('.journal-player');
if (player) {
  const video = player.querySelector('video');
  player.addEventListener('click', event => {
    const button = event.target.closest('[data-video]');
    if (!button) return;
    switch (button.dataset.video) {
      case 'play': video.play().catch(() => {}); break;
      case 'pause': video.pause(); break;
      case 'restart': video.currentTime = 0; video.play().catch(() => {}); break;
      case 'enlarge': {
        const enlarged = player.classList.toggle('journal-enlarged');
        button.textContent = enlarged ? 'Réduire' : 'Agrandir';
        button.setAttribute('aria-pressed', String(enlarged));
        break;
      }
    }
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && player.classList.contains('journal-enlarged')) player.querySelector('[data-video=enlarge]').click();
  });
}
