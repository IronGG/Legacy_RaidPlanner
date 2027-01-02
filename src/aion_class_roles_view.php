<section aria-labelledby="class-roles-title">
  <h2 id="class-roles-title">Rôles par classe AION 2</h2>
  <?php $sync = aion_class_sync_state(); $until = aion_class_sync_wait($sync, true); ?>
  <form class="class-catalog-sync" method="post" action="<?= $action ?>">
    <?= csrf_field() ?>
    <button class="btn btn-gold" name="do" value="sync_classes"<?= !aion_enabled() || $until > time() ? ' disabled' : '' ?>>Actualiser les classes</button>
    <span class="muted small">
      <?php if (!aion_enabled()): ?>Synchronisation AION 2 désactivée.
      <?php elseif (!empty($sync['retry'])): ?>Dernier essai en échec. Catalogue conservé.
      <?php elseif (!empty($sync['success'])): ?>Dernière actualisation le <?= e(date('d/m/Y à H:i', $sync['success'])) ?>.
      <?php else: ?>En attente de la première actualisation.<?php endif; ?>
      <?php if ($until > time()): ?>Prochain essai possible le <?= e(date('d/m/Y à H:i:s', $until)) ?>.<?php endif; ?>
    </span>
  </form>
  <?php if (!empty($sync['conflicts'])): ?>
    <p class="muted">Correspondances à vérifier avant association. <?= e(implode(', ', $sync['conflicts'])) ?>.</p>
  <?php endif; ?>
  <div class="class-role-grid">
    <?php foreach (aion_class_catalog() as $class): ?>
      <?php $settings = aion_class_role_settings($class['value']); ?>
      <form class="class-role-card" method="post" action="<?= $action ?>" aria-labelledby="class-role-<?= (int) $class['id'] ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $class['id'] ?>">
        <h3 id="class-role-<?= (int) $class['id'] ?>">
          <?= class_icon($class['value'], 40) ?>
          <?= e($class['value']) ?>
        </h3>
        <?php if (!$settings): ?><span class="muted small">Rôles à configurer</span><?php endif; ?>
        <fieldset>
          <legend>Rôles</legend>
          <div class="class-role-options">
            <?php foreach (all_options()['role'] as $role): ?>
              <?php if (!(int) $role['active']) continue; ?>
              <label>
                <input type="checkbox" name="roles[]" value="<?= (int) $role['id'] ?>"<?= in_array((string) $role['id'], $settings, true) ? ' checked' : '' ?>>
                <?= e($role['value']) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>
        <button class="btn btn-ghost" name="do" value="class_role">Enregistrer</button>
      </form>
    <?php endforeach; ?>
  </div>
</section>
