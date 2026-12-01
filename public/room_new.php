<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/room_form.php';
$me = require_login();
if (!can_create_room($me)) {
    flash('error', 'Seuls les raid leads et les officiers peuvent créer une salle.');
    redirect('index.php');
}

// Planification privée depuis un roster.
if (array_key_exists('roster_id', $_GET)) {
    require_once __DIR__ . '/../src/rosters.php';
    require_once __DIR__ . '/../src/roster_planning.php';
    $raw = $_GET['roster_id'];
    $roster = is_string($raw) && ctype_digit($raw) ? q('SELECT * FROM rosters WHERE id=?', [(int)$raw])->fetch() : false;
    if (!$roster || !roster_manage($me, $roster)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    $requests = &$_SESSION['roster_planning_requests'];
    if (!is_array($requests)) $requests = [];
    foreach ($requests as $key => $request) if ($request['time'] < time()-86400) unset($requests[$key]);
    $token = is_post() && is_string($_POST['planning_token'] ?? null) ? $_POST['planning_token'] : '';
    $valid = isset($requests[$token]) && $requests[$token]['member'] === (int)$me['id'] && $requests[$token]['roster'] === (int)$roster['id'];
    $values = [];
    if (is_post()) {
        foreach (['raid_id','difficulty_id','etape','objectif','starts_at'] as $key) if (is_string($_POST[$key] ?? null)) $values[$key] = $_POST[$key];
        try {
            if (!$valid) throw new RoomError('Formulaire expiré. Vérifie les informations puis réessaie.');
            if (!empty($requests[$token]['slug'])) redirect('room.php?r='.rawurlencode($requests[$token]['slug']));
            $slug = roster_planning_create((int)$roster['id'], $me, $_POST);
            $requests[$token]['slug'] = $slug;
            bot_roster_schedule();
            $previewMessage = 'Raid privé créé. Les membres et le Raid Leader ont été importés.';
            $createdSlug = $slug;
        } catch (RoomError $e) { $previewError = $e->getMessage(); }
    }
    if (!$valid || isset($createdSlug)) {
        $token = bin2hex(random_bytes(32));
        $requests[$token] = ['time'=>time(),'member'=>(int)$me['id'],'roster'=>(int)$roster['id'],'slug'=>null];
    }
    page_header('Planifier un raid', 'rosters');
    ?>
    <p class="room-create-back"><a class="btn btn-ghost" href="rosters.php">← Rosters</a></p>
    <section class="room-form-section"><h1>Planifier un raid</h1><p><?= e($roster['name']) ?> · <?= (int)$roster['troops'] ?> troupe(s) · Privée</p></section>
    <?php if (isset($previewMessage)): ?><p class="flash flash-ok"><?= e($previewMessage) ?></p><?php endif; ?>
    <?php if (isset($previewError)): ?><p class="flash flash-error"><?= e($previewError) ?></p><?php endif; ?>
    <?php if (isset($createdSlug)): ?>
      <p><a class="btn btn-gold" href="room.php?r=<?= e(rawurlencode($createdSlug)) ?>">Voir le raid privé</a></p>
    <?php else: room_roster_preview_render($roster, $values, $token); endif; ?>
    <script defer src="<?= e(asset_url('assets/JS/roster-planning.js')) ?>"></script>
    <?php
    page_footer();
    exit;
}

$errors = [];
// Un jeton par formulaire, conservé en session pour rendre les renvois idempotents.
$requests = &$_SESSION['room_create_requests'];
if (!is_array($requests)) $requests = [];
foreach ($requests as $key => $request) {
    if ($request['time'] < time() - 86400) unset($requests[$key]);
}
$token = is_post() && is_string($_POST['room_create_token'] ?? null) ? $_POST['room_create_token'] : '';
if (is_post() && isset($requests[$token]) && $requests[$token]['member'] === (int)$me['id'] && !empty($requests[$token]['slug'])) {
    redirect('room.php?r=' . rawurlencode($requests[$token]['slug']));
}
$validToken = isset($requests[$token]) && $requests[$token]['member'] === (int)$me['id'];
if (!$validToken) {
    $token = bin2hex(random_bytes(32));
    $requests[$token] = ['time'=>time(), 'member'=>(int)$me['id'], 'slug'=>null];
}

$v = room_form_values(null);
$v['kind'] = in_choice('kind', ['raid', 'donjon', 'abyss'], 'raid', $_GET);
if (is_post()) {
    [$v, $errors, $data] = room_form_read(null);
    if (!$validToken) $errors[] = 'Formulaire expiré. Vérifie les informations puis valide à nouveau.';
    $chosen = $_POST['character_id'] ?? [];
    $cid = 0;
    $joinSelf = false;
    if (!is_array($chosen) || count($chosen) > 1) {
        $errors[] = 'Choisis au maximum un personnage.';
    } elseif ($chosen !== []) {
        $rawCid = $chosen[0] ?? null;
        if (!is_string($rawCid) || !ctype_digit($rawCid) || !selected_character($me, (int) $rawCid)) {
            $errors[] = 'Choisis un personnage valide.';
        } else {
            $cid = (int) $rawCid;
            $joinSelf = true;
        }
    }
    if (!$errors) {
        try {
        $slug = room_create($data, $me, $joinSelf, $cid);
        $requests[$token]['slug'] = $slug;
        flash('ok', 'Salle créée. Partage le lien sur Discord pour que la légion la rejoigne.');
        redirect('room.php?r=' . rawurlencode($slug));
        } catch (RoomError $e) { $errors[] = $e->getMessage(); }
    }
}

page_header('Créer une salle', 'rooms');
?>
<p class="room-create-back"><a class="btn btn-ghost" href="index.php">← Toutes les salles</a></p>
<section class="rooms-hero room-create-hero"><div class="rooms-hero-copy"><span>LÉGION LEGACY · AION 2</span><h1>Créer une salle</h1><p>Préparez votre prochaine aventure en Atréia.</p></div></section>
<?php foreach ($errors as $err): ?><p class="flash flash-error"><?= e($err) ?></p><?php endforeach; ?>
<?php room_form_render($v, null, ['main'=>0, 'reserve'=>0], $token); ?>
<?php page_footer();
