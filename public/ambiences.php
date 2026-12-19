<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!is_leader(require_login())) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}

if (is_post()) {
    try {
        event_theme_save($_POST);
        flash('ok', 'Réglages du thème enregistrés.');
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('ambiences.php');
}

$settings = event_theme_settings();
$themes = event_themes();
page_header('Thèmes événementiels', 'admin', true);
admin_tabs('ambiences');
?>
<h1>Thèmes événementiels</h1>
<p><?= event_theme_is_active($settings) ? 'Thème actif sur le site.' : 'Aucun thème événementiel actif.' ?></p>
<form class="panel" method="post" id="event-theme-form">
  <?= csrf_field() ?>
  <label>Thème
    <select name="theme">
      <?php foreach ($themes as $key => $theme): ?>
        <option value="<?= e($key) ?>"<?= $key === $settings['theme'] ? ' selected' : '' ?>><?= e($theme['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><input type="checkbox" name="enabled" value="1"<?= $settings['enabled'] ? ' checked' : '' ?>> Activer le thème</label>
  <fieldset>
    <legend>Décorations</legend>
    <?php foreach ($themes as $key => $theme): ?>
      <div data-theme-options="<?= e($key) ?>"<?= $key !== $settings['theme'] ? ' hidden' : '' ?>>
        <?php foreach ($theme['decorations'] as $decoration => $label): ?>
          <label><input type="checkbox" name="decorations[]" value="<?= e($decoration) ?>"<?= in_array($decoration, $settings['decorations'], true) ? ' checked' : '' ?><?= $key !== $settings['theme'] ? ' disabled' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </fieldset>
  <label>Intensité de la neige
    <select name="intensity">
      <?php foreach (['light' => 'Légère', 'normal' => 'Normale', 'strong' => 'Forte'] as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= $key === $settings['intensity'] ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label><input type="checkbox" name="motion" value="1"<?= $settings['motion'] ? ' checked' : '' ?>> Animer les décorations</label>
  <fieldset>
    <legend>Période facultative</legend>
    <label>Début <input type="date" name="start" value="<?= e($settings['start']) ?>"></label>
    <label>Fin incluse <input type="date" name="end" value="<?= e($settings['end']) ?>"></label>
  </fieldset>
  <button type="button" class="btn btn-ghost" id="event-theme-preview" aria-pressed="false">Prévisualiser sur cette page</button>
  <button type="submit" class="btn btn-gold">Enregistrer</button>
</form>
<?php page_footer(runBackgroundTasks: false);
