<?php
// La racine du site ouvre l'accueil ; index.php reste l'entrée de la page Salles.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (is_string($requestPath) && str_ends_with($requestPath, '/') && !$_GET
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Location: home.php', true, 303);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/room_index_filters.php';
$me = require_login();
auto_archive();
$rooms = rooms_for_index();

// Le type est mémorisé sur la page complète. Les autres filtres restent dans l'URL.
$type = in_choice('type', array_keys(ROOM_FILTERS), null, $_GET) ?? ($_SESSION['room_filter'] ?? 'all');
if (!isset(ROOM_FILTERS[$type])) $type = 'all';
if (isset($_GET['type']) && !isset($_GET['partial'])) $_SESSION['room_filter'] = $type;
$filters = room_index_filters($_GET);
$partialUrl = 'index.php?' . http_build_query(['partial' => 1, 'type' => $type] + $filters);

if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Legacy-Fragment: 1');
    header('Cache-Control: no-store');
    render_filtered_room_index($rooms, $me, $type, $filters);
    exit;
}

journal_record_activity((int) $me['id'], 'salles');
page_header('Salles', 'rooms', true);
render_room_invites($me);
if (!site_feature_enabled('portal')) require __DIR__ . '/../src/journal_welcome.php';
?>
<div class="event-frame-shell">
<section class="rooms-hero">
  <div class="rooms-hero-copy"><span>LÉGION LEGACY · AION 2</span><h1>Salles</h1><p>Rassemblez vos compagnons et partez à la conquête d’Atréia.</p></div>
</section>
</div>

<form class="rooms-index-filters" method="get" action="index.php" aria-label="Filtrer les salles ouvertes">
  <label class="rooms-index-filter-search">Rechercher par mots-clés
    <input type="search" name="q" maxlength="100" placeholder="Salle, raid ou donjon" value="<?= e($filters['q'] ?? '') ?>">
  </label>
  <label>Type
    <select name="type">
      <?php foreach (ROOM_FILTERS as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= $key === $type ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Disponibilité
    <select name="availability">
      <option value="">Toutes</option>
      <?php foreach (ROOM_AVAILABILITY_FILTERS as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= ($filters['availability'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Date de départ (JJ/MM)
    <input type="text" name="day" maxlength="5" placeholder="JJ/MM" value="<?= e($filters['day'] ?? '') ?>">
  </label>
  <div class="rooms-index-filter-actions">
    <button class="btn btn-gold" type="submit">Filtrer</button>
    <a class="btn btn-ghost" href="index.php?type=all">Réinitialiser</a>
  </div>
</form>

<div data-live data-version="<?= e(rooms_signature()) ?>" data-version-url="api.php" data-partial-url="<?= e($partialUrl) ?>">
  <?php render_filtered_room_index($rooms, $me, $type, $filters); ?>
</div>

<?php page_footer();
