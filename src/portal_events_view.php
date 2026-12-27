<section class="portal-block" aria-labelledby="portal-events-title" data-portal-event-list>
  <div class="portal-events-heading">
    <h2 id="portal-events-title">Prochains événements</h2>
  <?php if ($events): ?>
    <div class="portal-event-filters" role="group" aria-label="Filtrer les prochains événements" hidden>
      <?php foreach (['all' => 'Tous', 'raid' => 'Raids', 'donjon' => 'Donjons', 'war' => 'Wars'] as $filter => $label): ?>
        <button type="button" data-event-filter="<?= e($filter) ?>" aria-pressed="<?= $filter === 'all' ? 'true' : 'false' ?>"><?= e($label) ?></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  </div>
  <?php if ($events): ?>
    <?php require __DIR__ . '/portal_event_rows_view.php'; ?>
    <p role="status" data-event-empty hidden>Aucun événement dans cette catégorie.</p>
  <?php else: ?>
    <p>Aucun événement à venir.</p>
  <?php endif; ?>
  <div class="portal-actions">
    <a class="btn btn-ghost" href="index.php">Toutes les salles</a>
    <a class="btn btn-ghost" href="war.php">Toutes les wars</a>
  </div>
</section>
