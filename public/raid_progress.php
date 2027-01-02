<?php
require __DIR__.'/../src/bootstrap.php';
$me=require_login();
$id=(int)($_GET['id']??$me['id']);
$self=$id===(int)$me['id'];
$m=member_by_id($id);
if (!$m) redirect('members.php');
if (!can_open_progress($me, $m)) { http_response_code(403); exit('Accès refusé.'); }
$isOfficer=is_officer($me);
$readOnly=!$self&&!can_manage_member($me,$m,'manage_progress');
$selfUrl='raid_progress.php'.($self?'':'?id='.$id);
function progress_reply(bool $ok, string $message, string $url): never {
    if (($_SERVER['HTTP_X_LEGACY_AUTOSAVE'] ?? '') === '1') {
        http_response_code($ok ? 200 : 422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>$ok,'message'=>$message]); exit;
    }
    flash($ok?'ok':'error',$message); redirect($url);
}
if (is_post() && $readOnly) { progress_reply(false,'Modification non autorisée.',$selfUrl); }
if (is_post() && ($_POST['form'] ?? '') === 'availability') {
    $new = [
        
        'jours' => implode(',', array_values(array_intersect(DAYS, (array) ($_POST['jours'] ?? [])))),
        'creneau' => in_str('creneau',120) ?: null,
        'inscription' => in_choice('inscription', INSCRIPTION, 'À confirmer'),
        'notes' => in_str('notes',600) ?: null,
    ];

    {
        $new['updated_at'] = time();
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($new)));
        q("UPDATE members SET $set WHERE id = ?", [...array_values($new), $m['id']]);
        progress_reply(true,'Disponibilités et notes enregistrées.',$selfUrl);
    }
}


$activeDays = member_days($m);
require __DIR__.'/../src/raid_progress.php';
$ids=array_map('intval',q('SELECT id FROM raid_catalog WHERE enabled=1 AND upcoming=0 ORDER BY position,id')->fetchAll(PDO::FETCH_COLUMN));
$selectedRaid=(int)($_GET['raid_id']??0);
if (!in_array($selectedRaid,$ids,true)) $selectedRaid=$ids[0]??0;
page_header($self?'Progression raid':'Progression de '.$m['pseudo'],'progression');
?>
<section class="page-head"><div><?php if (!$self): ?><h1><?= e('Progression de '.$m['pseudo']) ?></h1><?php endif; ?><p class="lede">Une progression commune à tous les personnages du compte.</p></div></section>
<?php if (!$self): require __DIR__.'/../src/availability_view.php'; endif; ?>
<?php require __DIR__.'/../src/raid_progress_view.php'; ?>
<script type="module" src="<?= e(asset_url('assets/JS/raid-progress.js')) ?>"></script>
<?php page_footer(); ?>
