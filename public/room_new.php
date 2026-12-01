<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/room_form.php';
$me = require_login();
if (!can_create_room($me)) {
    flash('error', 'Seuls les raid leads et les officiers peuvent créer une salle.');
    redirect('index.php');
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
    $cid=(int)($_POST['character_id']??0);
    if ($v['join_self'] && !selected_character($me,$cid)) $errors[]='Choisis un personnage valide.';
    if (!$errors) {
        try {
        $slug = room_create($data, $me, (bool) $v['join_self'],$cid);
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
