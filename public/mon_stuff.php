<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/aion_equipment.php';

$me = require_login();
if (!site_feature_enabled('stuff')) {
    header('Cache-Control: private, no-store');
    if (is_post()) {
        http_response_code(403);
        exit('Mon stuff est désactivé.');
    }
    redirect('daeva.php');
}
$characters = character_choices($me);
$input = $_GET['personnage'] ?? array_key_first($characters);
$requested = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$character = $requested === false ? null : ($characters[$requested] ?? null);
if ($characters && !$character) {
    http_response_code(404);
}
header('Cache-Control: no-store');
$aionId = (string) ($character['aion_char_id'] ?? '');
$linked = $aionId !== '' && preg_match('/^[A-Za-z0-9_-]+=*$/D', $aionId) === 1;
$accountId = (int) $me['id'];
if (is_post()) {
    $action = $_POST['action'] ?? '';
    $json = ($_POST['format'] ?? '') === 'json';
    $token = $_POST['token'] ?? null;
    if (!$linked || ($action !== 'refresh' && (!$json || $action !== 'refresh_step'))
        || ($action === 'refresh_step' && (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)))) {
        http_response_code($character ? 400 : 404);
        exit;
    }
    if ($json) session_write_close();
    $reply = aion_refresh_equipment($aionId, $accountId, $action === 'refresh_step' ? $token : null, $json);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        if ($reply['status'] === 'limited' || ($reply['status'] === 'blocked' && $reply['until'] > time())) {
            http_response_code(429);
            header('Retry-After: ' . max(1, $reply['until'] - time()));
        } elseif ($reply['status'] === 'error') {
            http_response_code(503);
        }
        $body = json_encode($reply, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $warmIcons = false;
        if (in_array($reply['status'], ['done', 'partial'], true)) {
            require_once __DIR__ . '/../src/bot_daeva.php';
            $warmIcons = bot_daeva_schedule_icons($aionId, (string) ($character['classe'] ?? ''));
        }
        if ($warmIcons) header('Content-Length: ' . strlen($body));
        echo $body;
        if ($warmIcons && !function_exists('fastcgi_finish_request')) {
            if (ob_get_level()) ob_flush();
            flush();
        }
        exit;
    }
    if (!empty($reply['notice'])) flash('warn', $reply['notice']);
    elseif ($reply['status'] === 'done') flash('ok', 'Équipement actualisé.');
    redirect('mon_stuff.php' . ($character ? '?personnage=' . (int) $requested : ''));
}
$equipment = $linked ? aion_character_equipment($aionId) : [];
$refreshAt = $linked ? aion_equipment_wait(aion_equipment_cache_key($aionId), $accountId) : 0;

page_header('Mon stuff', 'progression');
?>
<h1>Mon stuff</h1>
<?php if (!$characters): ?>
  <p>Aucun personnage enregistré. <a href="profile.php">Ouvrir mon profil</a></p>
<?php else: ?>
  <nav class="tabs stuff-characters" aria-label="Personnages">
  <?php foreach ($characters as $id => $choice): ?>
    <a href="mon_stuff.php?personnage=<?= (int) $id ?>"<?= $id === $requested ? ' aria-current="page"' : '' ?>><?= e($choice['character_name']) ?></a>
  <?php endforeach; ?>
  </nav>

  <?php if (!$character): ?>
    <p>Personnage indisponible. Sélectionne un personnage dans la liste.</p>
  <?php else: ?>
    <section class="panel stuff-profile" aria-labelledby="stuff-character">
      <?= character_avatar($character, 52) ?>
      <div>
        <h2 id="stuff-character"><?= e($character['character_name']) ?></h2>
        <p><?= e($character['classe'] ?? 'Classe inconnue') ?><?php if (!empty($character['aion_level'])): ?> · Niveau <?= (int) $character['aion_level'] ?><?php endif; ?> · CP <?= e(fmt_cp($character['cp'] ?? null)) ?></p>
      </div>
      <?php if ($linked && aion_enabled()): ?>
        <form method="post" id="stuff-refresh" data-refresh-at="<?= $refreshAt ?>" data-server-time="<?= time() ?>">
          <?= csrf_field() ?>
          <button class="btn btn-ghost" name="action" value="refresh"<?= $refreshAt > time() ? ' disabled' : '' ?>>Actualiser l’équipement</button>
          <p id="stuff-refresh-wait" class="muted small"><?= $refreshAt > time() ? 'Disponible à ' . e(fmt_dt($refreshAt)) : '' ?></p>
          <p id="stuff-refresh-status" class="muted small" role="status"></p>
        </form>
      <?php endif; ?>
    </section>
    <?php if (!$linked): ?>
      <p>Associe ce personnage à AION 2 depuis <a href="profile.php">ton profil</a> pour consulter son équipement.</p>
    <?php else: ?>
      <?php if (!empty($equipment['notice'])): ?><p class="muted"><?= e($equipment['notice']) ?></p><?php endif; ?>
      <p class="muted small"><?= !empty($equipment['at']) ? 'Dernière actualisation réussie le ' . e(fmt_dt((int) $equipment['at'])) : 'Aucune actualisation terminée.' ?></p>
      <?php if (!$equipment || !isset($equipment['equipment'])): ?>
        <p><?= aion_enabled() ? 'Actualise l’équipement pour charger la fiche de ce personnage.' : 'La synchronisation AION 2 est désactivée.' ?></p>
      <?php else: ?>
        <?php require __DIR__ . '/../src/aion_equipment_view.php'; ?>
      <?php endif; ?>
      <script defer src="<?= e(asset_url('assets/JS/stuff.js')) ?>"></script>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
<?php page_footer(runBackgroundTasks: false);
