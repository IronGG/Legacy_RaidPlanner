<?php if ($key === 'stats'): ?>
  <?php $dashboardStats = portal_widget_stats($me, portal_widget_enabled('stats')); ?>
  <section class="portal-block portal-dashboard-stats" aria-labelledby="portal-stats-title">
    <?php if ($emblem): ?>
      <img class="portal-stats-watermark" src="<?= e(portal_media_url($emblem, $draftPreview)) ?>" alt="" loading="lazy">
    <?php endif; ?>
    <h2 id="portal-stats-title">La Légion en chiffres</h2>
    <div class="portal-stats-divider" aria-hidden="true"><span></span></div>
    <dl>
      <?php foreach (portal_widget_options('stats') as $metric => $label): ?>
        <?php if (!isset($dashboardStats[$metric])) continue; ?>
        <div>
          <dt><?= e($label) ?></dt>
          <dd><span aria-hidden="true"><?= ['members' => '♟', 'characters' => '✦', 'raids' => '⚔'][$metric] ?></span> <?= (int) $dashboardStats[$metric] ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </section>
<?php elseif ($key === 'discord'): ?>
  <section class="portal-block portal-dashboard-discord" aria-labelledby="portal-discord-title">
    <h2 id="portal-discord-title"><img src="<?= e(asset_url('assets/discord-mark-white.svg')) ?>" alt=""> Rejoins notre Discord</h2>
    <?php $discordMessage = portal_widget_discord_message(); ?>
    <?php if ($discordMessage !== ''): ?><p><?= e($discordMessage) ?></p><?php endif; ?>
    <a class="btn portal-discord-join" href="<?= e(kv_get('portal_discord_url')) ?>">
      <img src="<?= e(asset_url('assets/discord-mark-white.svg')) ?>" alt="">
      Rejoindre le Discord <span aria-hidden="true">↗</span>
    </a>
  </section>
<?php elseif ($key === 'signups'): ?>
  <section class="portal-block" aria-labelledby="portal-signups-title">
    <h2 id="portal-signups-title">Mes inscriptions</h2>
    <?php if (($description = portal_widget_description('signups')) !== ''): ?><p class="muted"><?= e($description) ?></p><?php endif; ?>
    <?php $events = array_slice(portal_upcoming_events($me, true), 0, (int) kv_get('portal_signups_limit', '3')); ?>
    <?php if ($events): ?>
      <?php require __DIR__ . '/portal_event_rows_view.php'; ?>
    <?php else: ?>
      <p>Aucune inscription à venir.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>
