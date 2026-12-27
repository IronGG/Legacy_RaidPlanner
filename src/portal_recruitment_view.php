<?php
$recruitmentPriorities = portal_recruitment_priorities($preview);
$recruitmentClasses = portal_recruitment_classes();
$recruitmentLevels = portal_recruitment_levels();
?>
<?php foreach ($recruitmentLevels as $priority => $priorityLabel): ?>
  <?php $classGroup = array_intersect_key($recruitmentClasses, array_filter($recruitmentPriorities, static fn($value): bool => $value === $priority)); ?>
  <?php if (!$classGroup) continue; ?>
  <section class="portal-recruitment-group" data-priority="<?= e($priority) ?>" aria-labelledby="recruitment-<?= e($priority) ?>">
    <h3 id="recruitment-<?= e($priority) ?>"><?= e($priorityLabel) ?></h3>
    <ul class="portal-recruitment-list">
      <?php foreach ($classGroup as $class): ?>
        <li><?= class_icon($class, 32) ?><strong><?= e($class) ?></strong></li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
