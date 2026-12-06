<?php
declare(strict_types=1);

function progression_spaces(): array
{
    return [
        'personal' => ['label' => 'Mon espace Daeva', 'home' => 'daeva.php', 'tabs' => [
            'daeva.php' => 'Vue d’ensemble', 'raid_progress.php' => 'Progression raid', 'checklist.php' => 'Checklist',
        ]],
        'legion' => ['label' => 'Progression de la légion', 'home' => 'raid_legion.php', 'tabs' => [
            'raid_legion.php' => 'Progression raid',
        ]],
    ];
}

function page_header(string $title, string $active = '', bool $wide = false): void
{
    $me = current_member();
    $nav = [];
    $progressionSpaces = progression_spaces();
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $progressionSpace = null;
    foreach ($progressionSpaces as $space) {
        if (isset($space['tabs'][$currentPage])) { $progressionSpace = $space; break; }
    }
    if ($me) {
        $nav = ['progression'=>['daeva.php','Activités'], 'rooms'=>['index.php','Salles'], 'war'=>['war.php','War'], 'members'=>['members.php','Membres'], 'rosters'=>['rosters.php','Rosters'], 'roadmap'=>['roadmap.php','Roadmap']];
    } else {
        $nav = ['login' => ['login.php', 'Se connecter'], 'register' => ['register.php', "S'inscrire"]];
    }
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | <?= e(cfg('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/account-avatar.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/characters.css')) ?>">
<?php if ($currentPage === 'war.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/war.css')) ?>"><?php endif; ?>
<?php if (in_array($currentPage, ['room.php','rosters.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/raid-room.css')) ?>"><?php endif; ?>
<link rel="stylesheet" href="theme.php?v=<?= e(options_version()) ?>">
<?php if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['profile.php','account_settings.php','register.php','verification.php'], true) || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'raid_progress.php' || $currentPage === 'daeva.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/Profile.css')) ?>"><?php endif; ?>
<?php if (in_array($currentPage, ['index.php','history.php','room_new.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/rooms-index.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'room_new.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/room-create.css')) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/navigation.css')) ?>">
<?php if ($currentPage === 'rosters.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/rosters.css')) ?>"><script defer src="<?= e(asset_url('assets/JS/rosters.js')) ?>"></script><?php endif; ?>
<?php if ($currentPage === 'admin.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/admin-fold.css')) ?>"><?php endif; ?>
<script defer src="<?= e(asset_url('assets/JS/navigation.js')) ?>"></script>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<?php if ($active === 'register'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/register.css')) ?>"><?php endif; ?>
<script type="module" src="<?= e(asset_url('assets/JS/app.js')) ?>"></script>
<?php if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['raid_admin.php','dungeon_admin.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/officers.css')) ?>"><?php endif; ?>
<?php if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['raid_admin.php','dungeon_admin.php'], true)): ?><script type="module" src="<?= e(asset_url('assets/JS/officers.js')) ?>"></script><?php endif; ?>
<?php if ($currentPage === 'daeva.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/daeva.css')) ?>"><?php endif; ?>
<?php if ($active === 'progression'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/raid-progress.css')) ?>"><?php endif; ?>
<?php if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['checklist.php','checklist_admin.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/checklist.css')) ?>"><?php endif; ?>
<?php if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'performance.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/performance.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'documentation.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/documentation.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'confidentialite.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/privacy.css')) ?>"><?php endif; ?>
<?php if (in_array($currentPage, ['bot_admin.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/bot.css')) ?>"><?php endif; ?>
<?php if ($active === 'roadmap' || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'roadmap_admin.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/roadmap.css')) ?>"><?php endif; ?>
</head>
<body data-poll="<?= (int) cfg('poll_ms') ?>">
<header class="topbar">
  <a class="brand" href="<?= $me ? 'daeva.php' : 'login.php' ?>">
    <img src="assets/favicon.svg" width="28" height="28" alt="">
    <span><strong><?= e(cfg('app_name')) ?></strong><small><?= e(cfg('tagline')) ?></small></span>
  </a>
  <nav class="nav" aria-label="Navigation principale">
    <?php foreach ($nav as $key => [$href, $label]): ?>
      <?php if ($key === 'progression'): ?>
      <details class="legacy-menu"><summary<?= $active === 'progression' ? ' class="selected"' : '' ?>><?= nav_symbol($key) ?><?= e($label) ?></summary><div class="legacy-menu-panel">
      <?php foreach ($progressionSpaces as $space): ?><a href="<?= e($space['home']) ?>"<?= $progressionSpace === $space ? ' aria-current="true"' : '' ?>><?= e($space['label']) ?></a><?php endforeach; ?>
      </div></details>
      <?php else: ?>
      <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= nav_symbol($key) ?><?= e($label) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($me && is_officer($me)): ?><details class="legacy-menu"><summary<?= $active==='admin' ? ' class="selected"' : '' ?>><?= nav_symbol('admin') ?>Administration</summary><div class="legacy-menu-panel"><a href="admin.php">Espace officiers</a><?php if (is_leader($me)): ?><a href="performance.php">Espace admin</a><?php endif; ?></div></details><?php endif; ?>
  </nav>
    <?php if ($me): ?>
    <div class="nav-actions">
      <a class="nav-help" href="documentation.php" title="Aide du RaidPlanner" aria-label="Aide du RaidPlanner"<?= $currentPage === 'documentation.php' ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9 9a3 3 0 1 1 5 2.2c-1.3.8-2 1.4-2 3"/><path d="M12 17h.01"/></svg></a>
      <details class="legacy-menu account-menu"><summary><?php if ($avatar = account_avatar_url($me)): ?><img class="nav-account-avatar" src="<?= e($avatar) ?>" alt="" width="30" height="30"><?php else: ?><?= nav_symbol('members') ?><?php endif; ?><span><?= e($me['pseudo']) ?></span></summary><div class="legacy-menu-panel"><a href="profile.php">Mon profil</a><a href="account_settings.php">Paramètres du compte</a><form method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="legacy-logout">Se déconnecter</button></form></div></details>
    </div>
    <?php endif; ?>
</header>
<main class="wrap<?= $wide ? ' wrap-wide' : '' ?><?= in_array($currentPage, ['daeva.php', 'raid_progress.php', 'checklist.php', 'profile.php'], true) ? ' wrap-personal' : '' ?>">
<?php if ($me && $active === 'progression' && $progressionSpace !== null): ?>
<nav class="raid-space-nav" aria-label="Activités">
<?php foreach ($progressionSpace['tabs'] as $url=>$label): ?>
<a href="<?= e($url) ?>"<?= basename($_SERVER['SCRIPT_NAME'] ?? '') === $url ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<?php foreach (take_flashes() as [$type, $msg]): ?>
  <p class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?></p>
<?php endforeach;
}

/** Adresse d'un fichier statique avec sa date de modification : le navigateur recharge le fichier après chaque mise à jour. */
function asset_url(string $path): string
{
    $file = APP_ROOT . '/public/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function page_footer(): void
{
    $privacy = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'confidentialite.php' ? ' aria-current="page"' : '';
    echo "</main>\n<footer class=\"site-footer\"><a href=\"confidentialite.php\"$privacy>Protection des données</a></footer>\n</body>\n</html>\n";
    background_tasks();
}

function select_field(string $name, array $options, ?string $current, string $empty = ''): string
{
    $h = '<select name="' . e($name) . '" id="f-' . e($name) . '">';
    if ($empty !== '') {
        $h .= '<option value="">' . e($empty) . '</option>';
    }
    foreach ($options as $o) {
        $h .= '<option value="' . e($o) . '"' . ($o === $current ? ' selected' : '') . '>' . e($o) . '</option>';
    }
    return $h . '</select>';
}

/** Choix de classe sous forme de grille d'emblèmes. */
function class_picker(string $name, ?string $current): string
{
    $h = '<div class="class-picker" role="radiogroup" aria-label="Classe">';
    $classes = opts('classe', $current);
    $current = $current ?: (in_array('Autre', $classes, true) ? 'Autre' : ($classes[0] ?? null));
    foreach ($classes as $c) {
        $h .= '<label class="class-option"><input type="radio" name="' . e($name) . '" value="' . e($c) . '"'
            . ($c === $current ? ' checked' : '') . '>' . class_icon($c, 44) . '<span>' . e($c) . '</span></label>';
    }
    return $h . '</div>';
}

function chip_group(string $name, array $options, ?string $current, bool $multi = false, array $currentMulti = []): string
{
    $h = '<div class="chips">';
    $isList = array_is_list($options); // liste simple : valeur = libellé ; sinon clé => libellé
    foreach ($options as $value => $label) {
        if ($isList) $value = $label;
        $checked = $multi ? in_array((string) $value, $currentMulti, true) : ((string) $value === (string) $current);
        $h .= '<label class="chip-input"><input type="' . ($multi ? 'checkbox' : 'radio') . '" name="' . e($name) . ($multi ? '[]' : '')
            . '" value="' . e($value) . '"' . ($checked ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    }
    return $h . '</div>';
}

function member_badges(array $m, bool $withStatus = true): string
{
    $b = [];
    // Un seul tag de permission : le plus élevé
    $rank = member_rank($m);
    if ($rank === 'leader') $b[] = '<span class="badge badge-leader">Admin</span>';
    elseif ($rank === 'officer') $b[] = '<span class="badge badge-officer">Officier</span>';
    elseif ($rank === 'raid_lead') $b[] = '<span class="badge badge-lead">Raid lead</span>';
    if ((int) ($m['shot_caller'] ?? 0)) $b[] = '<span class="badge badge-gold">Shot caller</span>';
    if ((int) ($m['helper'] ?? 0)) $b[] = '<span class="badge">Helper</span>';
    if ((int) ($m['clear_semaine'] ?? 0)) $b[] = '<span class="badge badge-muted">Clear cette semaine</span>';
    if ($withStatus && ($m['inscription'] ?? '') === 'À confirmer') $b[] = '<span class="badge badge-muted">À confirmer</span>';
    if ($withStatus && ($m['inscription'] ?? '') === 'Indisponible') $b[] = '<span class="badge badge-danger">Indisponible</span>';
    return implode('', $b);
}

/** Onglets de l'espace officiers. */
function admin_tabs(string $active): void
{
    $pending = (int) q('SELECT COUNT(*) FROM members WHERE verifie = 0')->fetchColumn();
    $tabs = ['verification' => ['verification.php', 'Comptes à vérifier (' . $pending . ')'], 'admin' => ['admin.php', 'Accès et semaine'], 'lists' => ['lists.php', 'Listes du site'], 'raid_admin' => ['raid_admin.php', 'Gestion des raids'], 'dungeon_admin' => ['dungeon_admin.php', 'Gestion des donjons'], 'abyss_admin' => ['abyss_admin.php', 'Gestion des Abysses'], 'checklist_admin' => ['checklist_admin.php', 'Checklists']];
    $technical = in_array($active, ['performance','roadmap_admin','bot_admin'], true);
    if ($technical) {
        if (!($me = current_member()) || !is_leader($me)) return;
        $tabs = ['performance'=>['performance.php','Performances'], 'roadmap_admin'=>['roadmap_admin.php','Roadmap'], 'bot_admin'=>['bot_admin.php','Bot Discord']];
    }
    echo '<nav class="tabs" aria-label="'.($technical?'Espace admin':'Espace officiers').'">';
    foreach ($tabs as $key => [$href, $label]) {
        echo '<a href="' . e($href) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav>';
}

function nav_symbol(string $key): string
{
    $paths = ['rosters'=>'<circle cx="9" cy="7" r="3"/><path d="M2 21v-3a7 7 0 0 1 14 0v3M16 4a3 3 0 0 1 0 6m2 3a5 5 0 0 1 4 5v3"/>','progression'=>'<path d="M3 20V4m0 16h18M7 15l5-5 4 3 5-7"/>','rooms'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M15 12h1"/>','war'=>'<path d="m4 3 17 17M20 3 3 20M3 15l6 6m6-6 6 6"/>','members'=>'<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>','roadmap'=>'<path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2zM9 3v16m6-14v16"/>','admin'=>'<path d="m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6zM8 12l3 3 5-6"/>'];
    return isset($paths[$key]) ? '<svg class="nav-symbol" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">'.$paths[$key].'</svg>' : '';
}
