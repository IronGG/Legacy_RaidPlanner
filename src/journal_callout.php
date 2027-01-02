<?php if (site_feature_enabled('journal')):
require_once __DIR__ . '/daeva_journal.php';
$journalSummary = journal_progress($me);
$journalOnPortal = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'home.php';
if ($journalOnPortal && ($journalSummary['next'] || $journalSummary['waiting'])):
?>
<section class="card journal-callout journal-callout-compact" aria-labelledby="portal-journal-title">
  <div class="journal-callout-content">
    <div class="journal-callout-heading">
      <span class="journal-callout-emblem" aria-hidden="true"><i></i><i></i></span>
      <div>
        <h2 id="portal-journal-title">Journal du Daeva</h2>
        <p class="journal-kicker">Ton parcours d’intégration</p>
      </div>
    </div>
    <?php journal_meter($journalSummary); ?>
    <div class="journal-callout-footer">
      <div class="journal-callout-next">
        <small>Prochaine mission</small>
        <strong><?= e($journalSummary['next']['title'] ?? $journalSummary['waiting']) ?></strong>
      </div>
      <a class="btn btn-gold" href="journal.php">Reprendre mon aventure →</a>
    </div>
  </div>
</section>
<?php elseif (!$journalOnPortal): ?>
<section class="card journal-callout"><div><p class="journal-kicker">TON PARCOURS D’INTÉGRATION</p><h2>Journal du Daeva</h2><?php journal_meter($journalSummary); ?>
<?php if ($journalSummary['next']): ?><p>Prochaine mission · <?= e($journalSummary['next']['title']) ?></p><a class="btn btn-gold" href="journal.php">Reprendre mon aventure →</a><?php else: ?><a class="btn btn-ghost" href="journal_aide.php">Retrouver les tutoriels</a><?php endif; ?>
</div></section>
<?php endif; endif; ?>
