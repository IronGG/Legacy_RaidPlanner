<?php
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/portal_content.php';
require __DIR__ . '/../src/portal_media.php';
require __DIR__ . '/../src/portal_events.php';
require __DIR__ . '/../src/portal_official_news.php';
require __DIR__ . '/../src/portal_layout.php';
require __DIR__ . '/../src/portal_visibility.php';
require __DIR__ . '/../src/portal_widgets.php';

$me = current_member();
$preview = isset($_GET['preview']);
$publicPreview = ($_GET['preview'] ?? null) === 'public';
$draftPreview = $preview && !in_array($_GET['preview'], ['public', 'members'], true);
if (!$preview && !site_feature_enabled('portal')) {
    header('Cache-Control: no-store');
    if ($me !== null && !member_has_full_access($me)) {
        // Sans portail, un compte pas encore vérifié garde une page d'accueil réduite au message.
        page_header('Accueil', 'home');
        require __DIR__ . '/../src/portal_verify_notice_view.php';
        page_footer(runBackgroundTasks: false);
        exit;
    }
    redirect($me === null ? 'login.php' : 'index.php');
}
if ($preview) {
    header('Cache-Control: no-store');
    if (!$me || !is_officer($me)) {
        http_response_code(403);
        exit('Aperçu réservé aux officiers de la légion.');
    }
}
if ($publicPreview) {
    $me = null;
}
$audience = $me === null ? 'public' : 'members';
$awaitingVerification = !$preview && $me !== null && !member_has_full_access($me);
$blocks = portal_blocks($draftPreview);
$media = [];
foreach (portal_media_list($me !== null) as $item) {
    if ($draftPreview || portal_can_view($item['kind'], $me)) {
        $media[$item['kind']][] = $item;
    }
}
$banner = $media['banner'][0] ?? null;
$emblem = $media['emblem'][0] ?? null;
page_header($preview ? 'Aperçu de l’accueil' : 'Accueil', 'home', true);
?>
<?php if ($preview): ?>
  <p>
    <?php if ($draftPreview): ?>
      <a href="portal_admin.php">Aperçu des brouillons · Retour à l’éditeur</a>
    <?php else: ?>
      <a href="portal_admin.php?layout=1&amp;audience=<?= e($audience) ?>">Aperçu <?= $publicPreview ? 'Public' : 'Membres' ?> · Retour à la disposition</a>
    <?php endif; ?>
  </p>
<?php endif; ?>
<div class="event-frame-shell">
<section class="portal-hero" aria-labelledby="portal-title">
  <?php if ($banner): ?>
    <img class="portal-hero-masthead" src="<?= e(portal_media_url($banner, $draftPreview)) ?>" alt="">
  <?php endif; ?>
  <?php if ($emblem): ?>
    <img class="portal-hero-emblem" src="<?= e(portal_media_url($emblem, $draftPreview)) ?>" alt="Emblème de la légion">
  <?php endif; ?>
  <a class="portal-hero-game-logo" href="https://aion2.plaync.com/fr-fr/index" aria-label="Site officiel d’AION 2">
    <img src="assets/aion2-logo.png" width="154" height="154" alt="">
  </a>
  <div class="portal-hero-copy">
    <h1 id="portal-title"><span class="portal-hero-legion">Légion</span> <span class="portal-hero-legacy">Legacy</span></h1>
    <?php if ($me): ?><p class="portal-hero-welcome">Heureux de te revoir, <?= e($me['pseudo']) ?> !</p><?php endif; ?>
    <p class="portal-hero-intro">
      <?php if ($me): ?>
        Prépare tes ailes, retrouve ta bande de cassos et reprends ta place dans le flux tendu.
        <strong class="portal-hero-invitation">Unis dans le chaos, légendaires en flux tendu.</strong>
      <?php else: ?>
        Une bande de héros improbables, unis dans l'adversité, légendaires dans leurs conneries et toujours en flux tendu.
        <strong class="portal-hero-invitation">Unis dans le chaos, légendaires en flux tendu.</strong>
      <?php endif; ?>
    </p>
    <?php if (!$me): ?>
      <div class="portal-actions">
        <a class="btn btn-gold" href="login.php">Se connecter</a>
        <a class="btn btn-ghost" href="register.php">S’inscrire</a>
      </div>
    <?php endif; ?>
  </div>
  <?php
  $showRules = !empty($blocks['reglement']['title']) && !empty($blocks['reglement']['body'])
      && ($draftPreview || portal_can_view('reglement', $me));
  ?>
  <?php if ($showRules || !empty($media['audio'])): ?>
    <div class="portal-hero-side">
      <?php if ($showRules): ?>
        <a class="portal-rules-link" href="reglement.php<?= $draftPreview ? '?preview=1' : '' ?>">
          <span class="portal-rules-icon" aria-hidden="true">📜</span>
          <span>Lire le règlement</span>
        </a>
      <?php endif; ?>
      <?php require __DIR__ . '/../src/portal_media_view.php'; ?>
    </div>
  <?php endif; ?>
</section>
</div>
<?php if (!$preview && $me && !$awaitingVerification && site_feature_enabled('journal')) { require __DIR__ . '/../src/journal_callout.php'; require __DIR__ . '/../src/journal_welcome.php'; } ?>
<div class="portal-home-panels">
<?php
$layout = portal_layout($audience);
$placed = $layout['blocks'];
$widgets = [
    'stats' => portal_widget_enabled('stats') !== [],
    'discord' => kv_get('portal_discord_url') !== '',
    'signups' => $me !== null && !$awaitingVerification,
];
uasort($placed, static fn(array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);
?>
<?php if ($awaitingVerification && (!isset($placed['events']) || !portal_can_view('events', $me))): ?>
  <?php require __DIR__ . '/../src/portal_verify_notice_view.php'; ?>
<?php endif; ?>
<div class="portal-layout portal-layout-<?= (int) $layout['columns'] ?>">
<?php foreach (portal_layout_lanes($layout) as [$start, $laneWidth]): ?>
  <div class="portal-lane portal-col-<?= $start ?> portal-width-<?= $laneWidth ?> portal-layout-<?= $laneWidth ?>">
  <?php foreach ($placed as $key => [$column, $row, $width, $height]): ?>
    <?php if ($column < $start || $column >= $start + $laneWidth) continue; ?>
    <?php if (!$draftPreview && !portal_can_view($key, $me)) continue; ?>
    <?php if (isset($widgets[$key])) {
        if (!$widgets[$key] || kv_get('portal_widget_shown_' . $key, '1') !== '1') continue;
    } elseif ($key === 'events' ? !$me || $draftPreview : ($key !== 'official' && (($blocks[$key]['title'] ?? '') === '' || ($key !== 'recrutement' && ($blocks[$key]['body'] ?? '') === '')))) {
        continue;
    } ?>
    <div class="portal-cell portal-col-<?= $column - $start + 1 ?> portal-row-<?= $row ?> portal-width-<?= $width ?> portal-height-<?= $height ?>" data-portal-block="<?= e($key) ?>">
      <?php if ($key === 'events' && $awaitingVerification): ?>
        <?php require __DIR__ . '/../src/portal_verify_notice_view.php'; ?>
      <?php elseif ($key === 'events'): ?>
        <?php $events = portal_upcoming_events($me); require __DIR__ . '/../src/portal_events_view.php'; ?>
      <?php elseif ($key === 'official'): ?>
        <?php require __DIR__ . '/../src/portal_official_news_view.php'; ?>
      <?php elseif (isset($widgets[$key])): ?>
        <?php require __DIR__ . '/../src/portal_dashboard_view.php'; ?>
      <?php else: ?>
        <?php $blockKeys = [$key]; require __DIR__ . '/../src/portal_blocks_view.php'; ?>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endforeach; ?>
</div>
</div>
<script defer src="<?= e(asset_url('assets/JS/portal-events.js')) ?>"></script>
<script defer src="<?= e(asset_url('assets/JS/portal-news.js')) ?>"></script>
<?php page_footer(runBackgroundTasks: false);
