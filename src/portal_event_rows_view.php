<ul class="portal-events">
  <?php foreach ($events as $event): ?>
    <li>
      <a class="portal-event-row" data-kind="<?= e($event['kind']) ?>" href="<?= e($event['url']) ?>">
        <?php if ($event['image'] !== ''): ?>
          <img class="portal-event-art" loading="lazy" src="<?= e($event['image']) ?>" alt="">
        <?php endif; ?>
        <time class="portal-event-date" datetime="<?= e(date(DATE_ATOM, $event['starts'])) ?>"><?= e(fmt_dt($event['starts'])) ?></time>
        <strong class="portal-event-title"><?= e($event['title']) ?></strong>
        <span class="portal-event-type"><?= e($event['type']) ?><?= $event['notice'] !== '' ? ' · ' . e($event['notice']) : '' ?></span>
        <span class="portal-event-status"><?= e($event['status']) ?></span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>
