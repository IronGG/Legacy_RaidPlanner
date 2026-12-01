<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
auto_archive();
$rooms = rooms_for_index();

// Filtre raid / donjon, gardé pour la session
$type = in_choice('type', array_keys(ROOM_FILTERS), null, $_GET) ?? ($_SESSION['room_filter'] ?? 'all');
if (!isset(ROOM_FILTERS[$type])) $type = 'all';
if (isset($_GET['type'])) $_SESSION['room_filter'] = $type;

if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Legacy-Fragment: 1');
    header('Cache-Control: no-store');
    render_room_index($rooms, $me, $type);
    exit;
}

page_header('Salles', 'rooms', true);
?>
<section class="rooms-hero">
  <div class="rooms-hero-copy"><span>LÉGION LEGACY · AION 2</span><h1>Salles</h1><p>Rassemblez vos compagnons et partez à la conquête d’Atréia.</p></div>
</section>

<div data-live data-version="<?= e(rooms_signature()) ?>" data-version-url="api.php" data-partial-url="index.php?partial=1&amp;type=<?= e($type) ?>">
  <?php render_room_index($rooms, $me, $type); ?>
</div>

<?php page_footer();
