<!-- Disponibilités communes au compte -->
<form method="post" class="profile-form" action="<?= e($selfUrl) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="form" value="availability">

  <fieldset class="form-lock"<?= $readOnly ? ' disabled' : '' ?>>
    <details open class="card personal-availability"><summary class="card-header"><h2>Mes disponibilités</h2><small>Tous mes personnages</small></summary><div class="card-body">
      <fieldset class="field"><legend>Mes jours disponibles</legend><p class="muted">Sélectionne les jours où tu peux participer.</p><div class="days-row">
      <?php foreach(DAYS as $day): ?><label class="day-chip"><input type="checkbox" name="jours[]" value="<?= e($day) ?>"<?= in_array($day,$activeDays,true)?' checked':'' ?>><span><?= e($day) ?></span></label><?php endforeach; ?></div></fieldset>
      <div class="availability-fields"><div class="field"><label for="f-creneau">Créneaux horaires</label><textarea id="f-creneau" name="creneau" rows="2" maxlength="120"><?= e($m['creneau']) ?></textarea></div><div class="field panel-notes"><label for="f-notes">Notes / contraintes</label><div class="textarea-wrapper"><textarea id="f-notes" name="notes" rows="2" maxlength="600"><?= e($m['notes']) ?></textarea><span class="char-counter"><?= mb_strlen((string)$m['notes']) ?> / 600</span></div></div></div>
      <fieldset class="field"><legend>Ma disponibilité cette semaine</legend><div class="availability-status"><?php foreach(INSCRIPTION as $opt): $meta=['Confirmé'=>['✔','Je suis disponible'],'À confirmer'=>['◷','Je ne suis pas certain'],'Indisponible'=>['✖','Je ne pourrai pas venir']][$opt]; ?><label><input type="radio" name="inscription" value="<?= e($opt) ?>"<?= ($m['inscription']?:'À confirmer')===$opt?' checked':'' ?>><span><b><?= e($meta[0]) ?> <?= e($opt) ?></b><small><?= e($meta[1]) ?></small></span></label><?php endforeach; ?></div></fieldset>
      <footer class="availability-footer"><small>Ces informations aident les organisateurs à préparer les groupes.</small><?php if(!$readOnly): ?><button class="btn btn-gold" type="submit">Enregistrer</button><?php endif; ?></footer></div></details>
  </fieldset>
</form>
