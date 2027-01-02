<?php
/** Fenêtre d’accueil et de fin du parcours, partagée par les pages du journal. */
if (!site_feature_enabled('journal') || !$me) return;
$journalSeen = q("SELECT mission FROM daeva_journal_progress WHERE member_id=? AND mission IN ('_welcome','_celebrated')", [(int) $me['id']])->fetchAll(PDO::FETCH_COLUMN);
$journalWelcome = !in_array('_welcome', $journalSeen, true);
$journalCelebration = !$journalWelcome && isset($progress) && empty($progress['waiting']) && ($progress['total'] ?? 0) > 0 && $progress['done'] === $progress['total'] && !in_array('_celebrated', $journalSeen, true);
if (!$journalWelcome && !$journalCelebration) return;
$journalReturn = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<dialog class="journal-dialog journal-welcome" data-journal-welcome><div class="journal-welcome-inner"><img src="assets/Background/journal-embleme.webp" alt="">
<?php if ($journalWelcome): ?><h2>Bienvenue, <?= e($me['pseudo']) ?> !</h2><p>Prépare tes ailes, retrouve ta bande de cassos et rejoins la Légion.</p><form method="post" action="journal.php"><?= csrf_field() ?><input type="hidden" name="return_to" value="<?= e($journalReturn) ?>"><button class="btn btn-gold" name="action" value="start">Commencer mon aventure</button><button class="btn btn-ghost" name="action" value="welcome">Plus tard</button></form>
<?php else: ?><h2>Tu as accompli ton aventure !</h2><p>Unis dans le chaos, légendaires ensemble.</p><form method="post" action="journal.php"><?= csrf_field() ?><button class="btn btn-gold" name="action" value="celebrated">Continuer l’aventure</button></form><?php endif; ?>
</div></dialog>
