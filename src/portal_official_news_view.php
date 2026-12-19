<?php $newsSources = portal_news_sources(); $newsNow = time(); ?>
<section class="portal-block portal-official-news" aria-labelledby="portal-official-news-title" data-news-widget>
  <h2 id="portal-official-news-title">Actualités AION 2</h2>
  <div class="portal-news-tabs" aria-label="Catégories des actualités AION 2" data-news-tabs hidden>
    <?php foreach ($newsSources as $key => [$label]): ?>
      <button type="button" class="btn btn-ghost" id="portal-news-tab-<?= e($key) ?>"
              aria-controls="portal-news-panel-<?= e($key) ?>"><?= e($label) ?></button>
    <?php endforeach; ?>
  </div>
  <?php foreach ($newsSources as $key => [$label, $url]): ?>
    <?php $entries = json_decode(kv_get('portal_official_news_' . $key, '[]'), true) ?: []; ?>
    <section class="portal-news-category" id="portal-news-panel-<?= e($key) ?>" data-category="<?= e($key) ?>" aria-labelledby="portal-news-<?= e($key) ?>">
      <header class="portal-news-header">
        <h3 id="portal-news-<?= e($key) ?>"><?= e($label) ?></h3>
        <a href="<?= e($url) ?>" aria-label="<?= e($label) ?> sur le site officiel">Voir tout <span aria-hidden="true">↗</span></a>
      </header>
      <?php if ($entries): ?>
        <ul class="portal-news-items">
          <?php foreach ($entries as $entry): ?>
            <li>
              <a href="<?= e($entry['url']) ?>">
                <span class="portal-news-meta">
                  <time datetime="<?= e(date(DATE_ATOM, $entry['date'])) ?>"><?= e(fmt_day($entry['date'])) ?></time>
                  <?php if ($key === 'notice' && $entry['date'] <= $newsNow && $entry['date'] > $newsNow - 86400): ?>
                    <span class="portal-news-new">Nouveau</span>
                  <?php endif; ?>
                </span>
                <span><?= e($entry['title']) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</section>
