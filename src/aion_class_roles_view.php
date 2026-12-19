<section aria-labelledby="class-roles-title">
  <h2 id="class-roles-title">Rôles par classe AION 2</h2>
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
