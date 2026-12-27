<?php
// Inclus uniquement après authentification direction et contrôle CSRF du bootstrap.
$action=$_POST['action']??'';
try {
    if ($action==='diag_toggle') {
        $path = bot_diag_path().'.disabled';
        if (bot_diag_enabled()) {
            if (@file_put_contents($path, 'disabled', LOCK_EX) === false) throw new RuntimeException();
            flash('ok', 'Collecte désactivée.');
        } else {
            bot_diag_reset_history();
            if (!@unlink($path)) throw new RuntimeException();
            flash('ok', 'Collecte activée. Les mesures repartent de zéro.');
        }
    } elseif ($action==='diag_retry_job') {
        $id = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id || !discord_queue_retry_failed_job($id)) throw new UserError('Ce travail ne peut plus être relancé.');
        flash('ok', 'Travail remis en file pour le prochain traitement.');
    } elseif ($action==='diag_test') {
        if (time()<(int)($_SESSION['bot_diag_retry']??0)) throw new UserError('Attends 30 secondes entre les tests.');
        $_SESSION['bot_diag_retry']=time()+30;
        $start=hrtime(true);
        try { $r=discord_api('GET','/users/@me'); $ok=!empty($r['id']); } catch(Throwable $e) {$ok=false;}
        $_SESSION['bot_diag_test']=['at'=>time(),'ok'=>$ok,'ms'=>(hrtime(true)-$start)/1e6];
    } else { throw new UserError('Action inconnue.'); }
} catch(Throwable $e) { flash('error',$e instanceof UserError?$e->getMessage():'Diagnostic : action impossible.'); }
redirect('bot_admin.php?tab=diagnostic');
