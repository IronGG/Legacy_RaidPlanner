<?php
$gear = array_filter($equipment['equipment'], static fn(array $item): bool => !str_starts_with($item['slotPosName'], 'Arcana'));
$arcana = count($gear) < count($equipment['equipment']);
$info = $equipment['info'] ?? [];
$stats = $info['stat']['statList'] ?? [];
$titles = $info['title'] ?? null;
$characterProfile = array_intersect_key($info['profile'] ?? [], array_flip(['className', 'characterLevel', 'combatPower', 'titleId']));
$sections = array_filter([
    'equipment' => $gear || !empty($equipment['companions']['pet']['name']) || !empty($equipment['companions']['wing']['name']) ? 'Équipement' : null,
    'arcana' => $arcana ? 'Arcanas' : null,
    'skills' => !empty($equipment['skills']) ? 'Compétences et Stigmas' : null,
    'board' => !empty($info['daevanion']['boardList']) ? 'Daevanion' : null,
    'stats' => $stats || isset($characterProfile['combatPower']) ? 'Statistiques' : null,
    'progression' => $titles || !empty($equipment['appearances']) || !empty($equipment['companions']['wingSkin']['name'])
        || array_filter(array_column($stats, 'statSecondList')) ? 'Progression' : null,
]);
$snapshot = array_intersect_key($equipment, array_flip(['equipment', 'details', 'companions', 'boards', 'skills', 'appearances']));
$snapshot['info'] = ['profile' => $characterProfile, 'stat' => ['statList' => $stats],
    'title' => $titles, 'daevanion' => $info['daevanion'] ?? []];
require_once __DIR__ . '/daeva_media.php';
$boardStart = daeva_node_icon(['type' => 'Start'], (string) ($characterProfile['className'] ?? $character['classe'] ?? ''));
?>
<?php if (!$sections): ?>
    <p>Aucune donnée d’équipement publiée pour ce personnage.</p>
<?php else: ?>
    <section class="stuff-content" data-board-start="<?= e($boardStart) ?>" data-character-level="<?= (int) ($character['aion_level'] ?? 0) ?>">
      <template id="stuff-data"><?= e(json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) ?></template>
      <div class="stuff-tabs" role="tablist" aria-label="Détails du personnage" hidden>
        <?php foreach ($sections as $id => $label): ?>
          <button type="button" id="stuff-tab-<?= e($id) ?>" role="tab" aria-controls="stuff-<?= e($id) ?>" aria-selected="false" tabindex="-1"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>
      <?php foreach ($sections as $id => $label): ?>
        <section id="stuff-<?= e($id) ?>" role="tabpanel" aria-labelledby="stuff-tab-<?= e($id) ?>" tabindex="0" hidden></section>
      <?php endforeach; ?>
      <dialog class="frame" id="stuff-dialog" aria-labelledby="detail-title">
        <div class="detail-toolbar">
          <div id="detail-heading"></div>
          <button class="dismiss" type="button" autofocus>Fermer</button>
        </div>
        <div id="detail-content" class="detail-content" tabindex="0"></div>
      </dialog>
      <noscript><p>Active JavaScript pour consulter les onglets et les détails de l’équipement.</p></noscript>
    </section>
<?php endif; ?>
