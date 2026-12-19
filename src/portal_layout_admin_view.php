<?php $currentLayout = portal_layout($layoutAudience); ?>
<section class="portal-editor-card portal-layout-editor">
  <header class="portal-card-header">
    <h2>Disposition de l’accueil</h2>
    <a class="btn btn-ghost" href="portal_admin.php">Retour au portail</a>
  </header>
  <nav class="portal-editor-actions" aria-label="Disposition à modifier">
    <?php foreach (['public' => 'Public', 'members' => 'Membres'] as $audience => $label): ?>
      <a class="btn <?= $audience === $layoutAudience ? 'btn-gold' : 'btn-ghost' ?>"
         href="portal_admin.php?layout=1&amp;audience=<?= e($audience) ?>"
         <?= $audience === $layoutAudience ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    <a class="btn btn-ghost" href="home.php?preview=<?= e($layoutAudience) ?>">Prévisualiser la disposition</a>
  </nav>
  <p>Glisse un bloc sur une case libre, ou sélectionne le bloc puis la case. Les dimensions sont en colonnes × lignes.</p>
  <form method="post" data-layout-editor>
    <?= csrf_field() ?>
    <input type="hidden" name="layout" value="<?= e(json_encode($currentLayout, JSON_THROW_ON_ERROR)) ?>">
    <div class="portal-editor-actions">
      <label>Colonnes
        <select name="columns">
          <?php for ($column = 1; $column <= 3; $column++): ?>
            <option value="<?= $column ?>"<?= $currentLayout['columns'] === $column ? ' selected' : '' ?>><?= $column ?></option>
          <?php endfor; ?>
        </select>
      </label>
      <label>Taille du bloc sélectionné
        <select name="size" disabled>
          <option value="1x1">1 × 1</option>
          <option value="2x1">2 × 1</option>
          <option value="1x2">1 × 2</option>
          <option value="2x2">2 × 2</option>
        </select>
      </label>
    </div>
    <div class="portal-placement-grid" data-placement aria-label="Grille de l’accueil"></div>
    <div hidden data-placement-labels>
      <?php foreach (portal_layout_labels($layoutAudience) as $key => $label): ?>
        <span data-key="<?= e($key) ?>"><?= e($label) ?></span>
      <?php endforeach; ?>
    </div>
    <p role="status" data-placement-status></p>
    <div><button class="btn btn-gold" name="action" value="save_layout" data-placement-save disabled>Enregistrer la disposition</button></div>
  </form>
  <form method="post">
    <?= csrf_field() ?>
    <button class="btn btn-ghost" name="action" value="apply_model_layout">Appliquer les trois colonnes de la maquette</button>
  </form>
</section>
