<?php foreach ($blockKeys as $key): ?>
  <?php if (!isset($blocks[$key]) || $blocks[$key]['title'] === '' || ($key !== 'recrutement' && $blocks[$key]['body'] === '')) continue; ?>
  <section class="portal-block" id="<?= e($key) ?>" aria-labelledby="<?= e($key) ?>-title">
    <?php if ($key === 'actualites'): ?>
      <header class="portal-news-widget-heading">
        <h2 id="<?= e($key) ?>-title"><?= e($blocks[$key]['title']) ?></h2>
        <a href="annonce.php<?= !empty($draftPreview) ? '?preview=1' : '' ?>" aria-label="Voir toutes les annonces de la légion">Voir tout <span aria-hidden="true">↗</span></a>
      </header>
    <?php else: ?>
      <h2 id="<?= e($key) ?>-title"><?= e($blocks[$key]['title']) ?></h2>
    <?php endif; ?>
    <?php if ($key === 'actualites'): ?>
      <ul class="portal-news-items portal-legion-news">
        <?php foreach (array_slice(portal_announcements($blocks[$key]['body']), 0, 5) as $announcement): ?>
          <li class="portal-news-category">
            <a class="portal-legion-announcement"
               href="annonce.php?id=<?= e(portal_announcement_id($announcement)) ?><?= !empty($draftPreview) ? '&amp;preview=1' : '' ?>">
              <strong><?= e($announcement['title']) ?></strong>
              <span aria-hidden="true">→</span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php elseif ($blocks[$key]['body'] !== ''): ?>
      <p><?= e($blocks[$key]['body']) ?></p>
    <?php endif; ?>
    <?php if ($key === 'recrutement'): ?>
      <?php require __DIR__ . '/portal_recruitment_view.php'; ?>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
