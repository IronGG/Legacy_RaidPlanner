<?php $visibilityRoles = portal_visibility_roles($visibilityBlock); ?>
<form method="post" action="?edit=<?= e($visibilityBlock) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="visibility_block" value="<?= e($visibilityBlock) ?>">
  <fieldset class="portal-visibility">
    <legend>Qui peut voir ce bloc ?</legend>
    <?php foreach (portal_visibility_choices($visibilityBlock) as $role => $roleLabel): ?>
      <label class="portal-switch">
        <input type="checkbox" role="switch" name="visible_to[]" value="<?= e($role) ?>"<?= in_array($role, $visibilityRoles, true) ? ' checked' : '' ?>>
        <span><?= e($roleLabel) ?></span>
      </label>
    <?php endforeach; ?>
  </fieldset>
  <div><button class="btn btn-ghost" name="action" value="save_visibility">Enregistrer la visibilité</button></div>
</form>
