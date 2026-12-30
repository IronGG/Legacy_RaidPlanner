<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
auto_archive();

$slug = (string) ($_GET['r'] ?? '');
$room = room_by_slug($slug);
if ($room && !room_visible($room, $me)) $room = null;
if (!$room) {
    http_response_code(404);
    if (isset($_GET['partial'])) exit;
    page_header('Salle introuvable');
    echo '<div class="empty"><p>Cette salle n\'existe pas ou plus.</p><p><a class="btn btn-ghost" href="index.php">Retour aux salles</a></p></div>';
    page_footer();
    exit;
}

if (is_post()) {
    $target = (int) ($_POST['member_id'] ?? 0);
    try {
        $msg = match ((string) ($_POST['action'] ?? '')) {
            'answer_invite' => room_site_answer($room, $me, $_POST),
            'hold_place', 'release_place', 'cancel_invite', 'invite_member' => room_hold_action($slug, $me, $_POST),
            'roster_visibility' => room_set_roster_visibility($slug, $me, $_POST['visibility'] ?? null),
            'presence'   => room_set_presence($slug, $me, $_POST['presence'] ?? null),
            'join'       => room_join($slug, $me,false,(int)($_POST['character_id']??0), isset($_POST['position']) ? (filter_var($_POST['position'], FILTER_VALIDATE_INT) !== false ? (int)$_POST['position'] : throw new RoomError('Emplacement invalide.')) : null),
            'join_reserve' => room_join($slug, $me, true,(int)($_POST['character_id']??0)),
            'change_character' => room_change_character($slug,$me,(int)($_POST['character_id']??0)),
            'standby'    => room_standby($slug, $me),
            'step_up'    => room_step_up($slug, $me),
            'leave'      => room_leave($slug, (int) $me['id'], $me),
            'kick'       => room_leave($slug, $target, $me),
            'integrate_reserves' => room_integrate_reserves($slug, $me),
            'move'       => room_move($slug, $target, (string) ($_POST['to'] ?? ''), $me),
            'place'      => room_place($slug, $target, (int) ($_POST['position'] ?? -1), $me),
            'troop_leader', 'raid_leader' => room_set_raid_leader($slug, $target, $me),
            'slot_role'  => room_set_slot_role($slug, (int) ($_POST['position'] ?? -1), ($_POST['role'] ?? '') === '' ? null : (string) $_POST['role'], $me),
            'extend'     => room_extend($slug, (int) ($_POST['minutes'] ?? 30), $me),
            'close_join' => room_close_join($slug, $me),
            'finish'     => room_finish($slug, ($_POST['cleared'] ?? '') === '1', $me, (array)($_POST['participants'] ?? [])),
            'delete'     => room_delete($slug, $me),
            'cancel'     => room_cancel($slug, $me),
            default      => throw new RoomError('Action inconnue.'),
        };
        $result = ['ok' => true, 'message' => $msg];
        if (room_roster_link($room)) bot_roster_schedule();
    } catch (RoomError $e) {
        $result = ['ok' => false, 'message' => $e->getMessage()];
    }
    if ($result['ok'] && ($_POST['action'] ?? '') === 'delete') {
        flash('ok', $result['message']);
        redirect('index.php');
    }
    // Déplacement par glisser-déposer : réponse JSON, la page se met à jour sans rechargement
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result);
        exit;
    }
    flash($result['ok'] ? 'ok' : 'error', $result['message']);
    redirect('room.php?r=' . rawurlencode($slug));
}

if (isset($_GET['invite_options'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    if ($room['status'] !== 'active' || !can_manage_room($room, $me) || !room_holds_allowed($room)) {
        http_response_code(403);
        exit;
    }
    $id = (int)$room['id'];
    room_invite_options($room, $me, room_members_of([$id])[$id], room_holds($id));
    exit;
}

if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Legacy-Fragment: 1');
    header('Cache-Control: no-store');
    render_room_live($room, $me);
    exit;
}

page_header($room['title'], 'rooms');
?>
<p class="back"><a href="index.php">Toutes les salles</a></p>
<p class="toast" role="status" aria-live="polite" hidden></p>
<div class="room" data-live data-version="<?= (int) $room['version'] ?>" data-csrf="<?= e(csrf_token()) ?>" data-action="room.php?r=<?= e(rawurlencode($slug)) ?>"
     data-version-url="api.php?r=<?= e(rawurlencode($slug)) ?>" data-partial-url="room.php?r=<?= e(rawurlencode($slug)) ?>&amp;partial=1">
  <?php render_room_live($room, $me); ?>
</div>
<?php page_footer();
