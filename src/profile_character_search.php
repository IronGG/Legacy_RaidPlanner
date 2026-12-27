<form method="post" action="<?= e($selfUrl) ?>" class="hero-extra-form character-search-form">
  <?= csrf_field() ?>
  <input type="hidden" name="form" value="alt_search">
  <input type="hidden" name="character_id" value="<?= (int)$searchCid ?>">
  <label>Nom du personnage sur <?= e(aion_settings()['server_name']) ?>
    <input name="alt_name" required maxlength="20" autocomplete="off" placeholder="Nom en jeu…" value="<?= e($searchName) ?>">
  </label>
  <button class="btn" type="submit">Rechercher sur AION 2</button>
  <p class="muted small">Les informations du personnage seront récupérées automatiquement depuis AION 2.</p>
</form>
