<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/portal_official_news.php';

$me = require_login();
if (!is_leader($me)) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}
header('Cache-Control: no-store');

if (is_post()) {
    try {
        if (($_POST['action'] ?? '') === 'connection') {
            aion_save_settings($_POST);
        } elseif (($_POST['action'] ?? '') === 'equipment_limits') {
            aion_save_equipment_limits($_POST);
        } elseif (($_POST['action'] ?? '') === 'feeds') {
            $enabled = $_POST['feeds'] ?? [];
            if (!is_array($enabled) || array_diff($enabled, array_keys(portal_news_sources()))) {
                throw new InvalidArgumentException('Rubrique invalide.');
            }
            tx(function () use ($enabled): void {
                foreach (array_keys(portal_news_sources()) as $key) {
                    kv_set('portal_news_enabled_' . $key, in_array($key, $enabled, true) ? '1' : '0');
                }
            });
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
        flash('ok', 'Configuration AION 2 enregistrée.');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    }
    redirect('aion_admin.php');
}

$settings = aion_settings();
$stats = aion_stats();
$lastAttempt = (int) q('SELECT MAX(sync_tried_at) FROM members')->fetchColumn();
$issues = q("SELECT id, pseudo, sync_status, sync_message, sync_tried_at FROM members
    WHERE sync_status IN ('not_found', 'error') ORDER BY sync_tried_at DESC, id LIMIT 10")->fetchAll();

page_header('API AION 2', 'admin', true);
admin_tabs('aion_admin');
?>
<h1>API AION 2</h1>
<div class="aion-diagnostic-grid">
  <section class="panel" aria-labelledby="aion-character-diagnostic">
    <h2 id="aion-character-diagnostic">Services personnages</h2>
    <dl>
      <dt>Synchronisation</dt><dd><?= aion_enabled() ? 'Activée' : 'Désactivée' ?></dd>
      <dt>Serveur</dt><dd><?= e($settings['server_name']) ?></dd>
      <dt>Relecture des fiches</dt><dd>Toutes les <?= (int) $settings['refresh_hours'] ?> h</dd>
      <dt>Dernière tentative enregistrée</dt><dd><?= $lastAttempt ? e(fmt_dt($lastAttempt)) : 'Aucune' ?></dd>
      <dt>Dernière fiche synchronisée</dt><dd><?= $stats['last'] ? e(fmt_dt($stats['last'])) : 'Aucune' ?></dd>
    </dl>
    <p><?= (int) $stats['ok'] ?> à jour · <?= (int) $stats['not_found'] ?> introuvable(s) · <?= (int) $stats['error'] ?> en erreur · <?= (int) $stats['never'] ?> jamais lue(s)</p>
    <details class="admin-fold">
      <summary>Configuration de la connexion</summary>
      <form class="form admin-fold-body" method="post">
        <?= csrf_field() ?>
        <label><input type="checkbox" role="switch" name="enabled" value="1"<?= $settings['enabled'] ? ' checked' : '' ?>> Synchronisation des personnages</label>
        <label>Région
          <select name="region">
            <?php foreach (['eu' => 'Europe', 'nae' => 'Amérique du Nord — Est', 'naw' => 'Amérique du Nord — Ouest', 'la' => 'Amérique latine', 'as' => 'Asie'] as $value => $label): ?>
              <option value="<?= e($value) ?>"<?= $settings['region'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Nom du serveur <input name="server_name" required maxlength="80" value="<?= e($settings['server_name']) ?>"></label>
        <label>Identifiant du serveur <input name="server_id" type="number" min="1" max="999999" required value="<?= (int) $settings['server_id'] ?>"></label>
        <label>Adresse de recherche <input name="search_url" type="url" required maxlength="300" value="<?= e($settings['search_url']) ?>"></label>
        <label>Adresse des fiches <input name="info_url" type="url" required maxlength="300" value="<?= e($settings['info_url']) ?>"></label>
        <?php foreach ([
            'refresh_hours' => ['Relecture des fiches (h)', 1, 168],
            'pause_ms' => ['Pause entre les appels d’une synchronisation (ms)', 400, 2000],
            'search_timeout' => ['Délai maximal de recherche (s)', 2, 10],
            'info_timeout' => ['Délai maximal de lecture d’une fiche (s)', 2, 10],
            'news_timeout' => ['Délai maximal par flux officiel (s)', 2, 10],
        ] as $key => [$label, $min, $max]): ?>
          <label><?= e($label) ?> <input name="<?= e($key) ?>" type="number" min="<?= $min ?>" max="<?= $max ?>" required value="<?= (int) $settings[$key] ?>"></label>
        <?php endforeach; ?>
        <p class="muted small">Les adresses doivent servir les formats attendus par Legacy. Après un changement de serveur, vérifie les liens des personnages existants.</p>
        <button class="btn btn-gold" name="action" value="connection">Enregistrer la connexion</button>
      </form>
    </details>
    <details class="admin-fold">
      <summary>Délais d’actualisation de l’équipement</summary>
      <form class="form admin-fold-body" method="post">
        <?= csrf_field() ?>
        <label>Par personnage (s) <input name="equipment_character_seconds" type="number" min="300" max="3600" required value="<?= (int) $settings['equipment_character_seconds'] ?>"></label>
        <label>Par compte, tous personnages confondus (s) <input name="equipment_account_seconds" type="number" min="30" max="600" required value="<?= (int) $settings['equipment_account_seconds'] ?>"></label>
        <button class="btn btn-gold" name="action" value="equipment_limits">Enregistrer les délais</button>
      </form>
    </details>
    <p><a href="admin.php">Synchronisation dans l’Espace officiers</a></p>
  </section>
  <section class="panel" aria-labelledby="aion-news-diagnostic">
    <h2 id="aion-news-diagnostic">Flux du portail</h2>
    <p>Le planificateur actualise les rubriques au maximum une fois par heure. Sous Docker, le service <code>portal-news</code> utilise la même collecte.</p>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <?php foreach (portal_news_sources() as $key => [$label]): ?>
        <label><input type="checkbox" role="switch" name="feeds[]" value="<?= e($key) ?>"<?= kv_get('portal_news_enabled_' . $key, '1') === '1' ? ' checked' : '' ?>> Importer <?= e(mb_strtolower($label)) ?></label>
      <?php endforeach; ?>
      <button class="btn btn-ghost" name="action" value="feeds">Enregistrer les flux</button>
    </form>
    <ul class="access-list">
      <?php foreach (portal_news_sources() as $key => [$label, , $url]): ?>
        <?php
        $entries = json_decode(kv_get('portal_official_news_' . $key, '[]'), true) ?: [];
        $result = json_decode(kv_get('portal_news_diagnostic_' . $key, '{}'), true) ?: [];
        $host = (string) parse_url($url, PHP_URL_HOST);
        $retryAt = (int) kv_get('portal_news_retry_' . $host, '0');
        ?>
        <li>
          <div>
            <strong><?= e($label) ?></strong> · <?= count($entries) ?> en cache
            <div class="muted small"><?= e($host) ?></div>
            <?php if ($retryAt > time()): ?><div>Reprise des appels après <?= e(fmt_dt($retryAt)) ?></div><?php endif; ?>
            <?php if (isset($result['time'])): ?>
              <div><?= !empty($result['ok']) ? 'Import réussi' : 'Échec de l’import' ?> · <?= e(fmt_dt($result['time'])) ?><?= isset($result['ms']) ? ' · ' . (int) $result['ms'] . ' ms' : '' ?></div>
              <?php if (!empty($result['message'])): ?><div class="muted small"><?= e($result['message']) ?></div><?php endif; ?>
            <?php else: ?>
              <div class="muted small">Aucun diagnostic enregistré pour ce flux.</div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php if ($issues): ?>
  <details class="panel admin-fold">
    <summary><span>Dernières fiches à vérifier</span></summary>
    <div class="admin-fold-body">
      <ul class="access-list">
        <?php foreach ($issues as $member): ?>
          <li>
            <a class="access-name" href="profile.php?id=<?= (int) $member['id'] ?>"><?= e($member['pseudo']) ?></a>
            <span class="muted small"><?= e($member['sync_message'] ?: ($member['sync_status'] === 'not_found' ? 'Introuvable' : 'Erreur')) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </details>
<?php endif; ?>
<?php page_footer(runBackgroundTasks: false);
