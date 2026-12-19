<?php $hc=$heroMain?-1:(int)$hero['id']; $hn=$heroMain?$charName:$hero['name']; $linked=!empty($hero['aion_char_id']); $arm=$heroMain?$hero:array_merge($hero,['pseudo'=>$hn,'sync_status'=>$linked?'ok':'']); ?>
<section class="hero-banner-card">
<div class="hero-banner-top"><div class="hero-identity-group"><div class="hero-avatar-round">
<div class="avatar-fallback"><?= class_icon($hero['classe'],110) ?></div>
<?php if ($portrait = aion_safe_portrait($hero['aion_avatar'] ?? '')): ?><img class="avatar-img hero-portrait" src="<?= e($portrait) ?>" alt="Portrait de <?= e($hn) ?>"><?php endif; ?>
<span class="hero-class-badge"><?= class_icon($hero['classe'],54) ?><span class="hero-class-level"><?= e($hero['aion_level'] ?? '—') ?></span></span></div>
<div class="hero-info-stack"><span class="hero-kind"><?= $heroMain?'★ Personnage principal':'Personnage secondaire' ?></span><div class="hero-title-actions"><h2><?= e($hn) ?></h2>
<?php if (!$readOnly): ?><button type="button" class="btn-icon-edit" data-hero-edit="hero-edit-<?= $hc ?>" aria-label="Modifier">✎</button><form method="post" action="<?= e($selfUrl) ?>" data-confirm="Supprimer cette fiche ? Le compte et la progression raid seront conservés."><?= csrf_field() ?><input type="hidden" name="form" value="<?= $heroMain?'character_remove_main':'character_delete' ?>"><input type="hidden" name="character_id" value="<?= $hc ?>"><button class="btn-icon-edit hero-delete" aria-label="Supprimer">🗑</button></form><?php endif; ?></div>
<p class="hero-meta-line">GS <strong><?= e(fmt_gs($hero['gs'])) ?></strong> <span class="sep">|</span> CP <strong><?= e(fmt_cp($hero['cp'])) ?></strong></p>
<div class="hero-meta-line hero-role-line">
  <?= e($hero['classe']) ?>
  <span class="sep" aria-hidden="true">|</span>
  <?php $heroRoles = aion_character_roles($hero); ?>
  <?php foreach ($heroRoles as $role): ?>
    <span class="hero-role-badge <?= e(role_class($role)) ?>"><?= role_icon($role, 20) ?><?= e($role) ?></span>
  <?php endforeach; ?>
  <?php if (!$heroRoles): ?><span>Rôle à configurer</span><?php endif; ?>
</div>
<p class="hero-meta-line hero-meta-sub">🏛 Serveur <?= e(aion_settings()['server_name']) ?> | ⚜ <?= e($hero['aion_legion'] ?: '—') ?></p>
<div class="hero-bottom-row"><span class="status-pill <?= $linked?'status-confirmed':'status-pending' ?>"><?= $linked?'✔ Synchronisé':'À synchroniser' ?></span><div class="hero-armory-group"><?= $linked?armory_links_html($arm,'armory-links'):'' ?></div></div></div></div></div>
<?php if (!$readOnly): ?><div class="hero-actions"><?php if ($linked && aion_enabled()): ?><form method="post" action="<?= e($selfUrl) ?>"><?= csrf_field() ?><input type="hidden" name="form" value="alt_refresh"><input type="hidden" name="character_id" value="<?= $hc ?>"><button class="btn">Synchroniser</button></form><?php endif; ?></div>
<div class="game-sync-box" id="hero-edit-<?= $hc ?>" hidden><?php $searchCid=$hc; $searchName=$hn; if(aion_enabled()) include __DIR__.'/profile_character_search.php'; ?>
</div><?php endif; ?></section>
