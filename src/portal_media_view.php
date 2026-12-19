<?php
$audio = $media['audio'][0] ?? null;
$floatingPlayer = $floatingPlayer ?? false;
?>
<?php if ($audio): ?>
  <div class="portal-player<?= $floatingPlayer ? ' portal-player-floating is-compact' : '' ?>" data-portal-player<?= $floatingPlayer ? ' hidden' : '' ?><?= !empty($preview) ? ' data-preview' : '' ?><?= $audio && empty($preview) && kv_get('portal_audio_autoplay') === '1' ? ' data-autoplay' : '' ?>>
    <audio controls preload="<?= $floatingPlayer ? 'none' : 'metadata' ?>" aria-label="Musique de l'accueil" src="<?= e(portal_media_url($audio, $draftPreview ?? !empty($preview))) ?>"></audio>
    <div class="portal-player-controls" hidden>
      <?php if (!$floatingPlayer): ?>
        <div class="portal-player-title"><?= e($audio['label'] ?: 'Hymne de la Légion') ?></div>
        <canvas class="portal-player-wave" data-player-wave width="320" height="32" aria-hidden="true"></canvas>
      <?php endif; ?>
      <button class="btn btn-ghost" type="button" data-player-play aria-label="Lire la musique">▶</button>
      <?php if (!$floatingPlayer): ?>
        <div class="portal-player-jump">
          <button type="button" data-player-jump="-15" aria-label="Reculer de 15 secondes">◀Ⅰ</button>
          <button type="button" data-player-jump="15" aria-label="Avancer de 15 secondes">Ⅰ▶</button>
        </div>
      <?php endif; ?>
      <input type="range" data-player-seek min="0" max="0" value="0" step="1" aria-label="Position de lecture" disabled>
      <span data-player-time>0:00</span>
      <?php if (!$floatingPlayer): ?>
        <div class="portal-player-sound">
          <button class="btn btn-ghost" type="button" data-player-mute aria-label="Couper le son" aria-pressed="false">🔊</button>
          <input type="range" data-player-volume min="0" max="100" value="100" aria-label="Volume">
        </div>
      <?php endif; ?>
      <?php if ($floatingPlayer): ?>
        <button class="btn btn-ghost" type="button" data-player-expand aria-expanded="false" aria-label="Agrandir le lecteur">↗</button>
      <?php endif; ?>
      <span role="status" data-player-error></span>
    </div>
  </div>
<?php endif; ?>
