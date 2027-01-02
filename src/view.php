<?php
declare(strict_types=1);

require_once __DIR__ . '/event_themes.php';

function progression_spaces(): array
{
    $stuffTab = site_feature_enabled('stuff') ? ['mon_stuff.php' => 'Mon stuff'] : [];
    $journalTab = site_feature_enabled('journal') ? ['journal.php' => 'Journal du Daeva'] : [];
    return [
        'personal' => ['label' => 'Mon espace Daeva', 'home' => 'daeva.php', 'tabs' => [
            'daeva.php' => 'Vue d’ensemble', ...$stuffTab, ...$journalTab, 'raid_progress.php' => 'Progression raid', 'checklist.php' => 'Checklist',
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
    $themeSettings = event_theme_settings();
    $themeActive = event_theme_is_active($themeSettings);
    $themeAdmin = $currentPage === 'ambiences.php';
    $themeStyles = $themeAdmin ? event_themes() : ($themeActive ? [event_themes()[$themeSettings['theme']]] : []);
    $panelTheme = !in_array($currentPage, ['room.php', 'room_edit.php', 'room_new.php'], true);
    $progressionSpace = null;
    foreach ($progressionSpaces as $space) {
        if (isset($space['tabs'][$currentPage])) { $progressionSpace = $space; break; }
    }
    $fullAccess = $me !== null && member_has_full_access($me);
    if ($fullAccess) {
        $nav = ['progression'=>['daeva.php','Activités'], 'rooms'=>['index.php','Salles'], 'war'=>['war.php','War'], 'members'=>['members.php','Membres'], 'rosters'=>['rosters.php','Rosters']];
    } elseif (!$me && !in_array($active, ['home', 'login'], true)) {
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
<?php if ($active !== 'home'): ?><link rel="stylesheet" href="theme.php?v=<?= e(options_version()) ?>"><?php endif; ?>
<?php if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['profile.php','account_settings.php','register.php','verification.php'], true) || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'raid_progress.php' || $currentPage === 'daeva.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/Profile.css')) ?>"><?php endif; ?>
<?php if (in_array($currentPage, ['index.php','history.php','room_new.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/rooms-index.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'room_new.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/room-create.css')) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/navigation.css')) ?>">
<?php if ($active === 'home'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/home.css')) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/portal-player.css')) ?>">
<script defer src="<?= e(asset_url('assets/JS/portal-player.js')) ?>"></script>
<?php if ($currentPage === 'lists.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/class-roles.css')) ?>"><?php endif; ?>
<?php if ($active === 'portal_admin' || in_array($currentPage, ['legion_content.php', 'annonce.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/portal-admin.css')) ?>"><script defer src="<?= e(asset_url('assets/JS/portal-admin.js')) ?>"></script><?php endif; ?>
<?php if (in_array($active, ['home', 'portal_admin'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/portal-layout.css')) ?>"><?php endif; ?>
<?php if ($active === 'portal_admin' && ($_GET['layout'] ?? null) === '1'): ?><script defer src="<?= e(asset_url('assets/JS/portal-layout.js')) ?>"></script><?php endif; ?>
<?php if (in_array($currentPage, ['room.php','rosters.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/rosters.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'rosters.php'): ?><script defer src="<?= e(asset_url('assets/JS/rosters.js')) ?>"></script><?php endif; ?>
<?php if (in_array($currentPage, ['admin.php', 'aion_admin.php', 'bot_admin.php', 'journal_admin.php'], true)): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/admin-fold.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'journal_admin.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/journal-admin.css')) ?>"><?php endif; ?>
<?php if (in_array($currentPage, ['journal.php', 'journal_aide.php'], true) || (in_array($currentPage, ['daeva.php', 'home.php', 'index.php'], true) && $me && site_feature_enabled('journal'))): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/journal.css')) ?>"><script defer src="<?= e(asset_url('assets/JS/journal.js')) ?>"></script><?php endif; ?>
<?php if ($currentPage === 'content_transfer.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/content-transfer.css')) ?>"><?php endif; ?>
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
<?php if ($currentPage === 'bot_admin.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/bot.css')) ?>"><?php endif; ?>
<?php if ($currentPage === 'bot_admin.php'): ?><script defer src="<?= e(asset_url('assets/JS/bot-channel-picker.js')) ?>"></script><script defer src="<?= e(asset_url('assets/JS/bunny-admin.js')) ?>"></script><?php endif; ?>
<?php if ($themeActive || $themeAdmin): ?>
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/ambiences.css')) ?>">
<?php foreach ($themeStyles as $themeStyle): ?>
<link rel="stylesheet" href="<?= e(asset_url($themeStyle['stylesheet'])) ?>">
<?php endforeach; ?>
<script defer src="<?= e(asset_url('assets/JS/event-themes.js')) ?>"></script>
<?php endif; ?>
<?php if ($currentPage === 'mon_stuff.php'): ?><link rel="stylesheet" href="<?= e(asset_url('assets/CSS/stuff.css')) ?>"><?php endif; ?>
</head>
<body<?= $panelTheme ? ' class="site-panel-theme"' : '' ?> data-poll="<?= (int) cfg('poll_ms') ?>"
<?php if ($themeActive): ?>
  data-event-theme="<?= e($themeSettings['theme']) ?>"
  data-event-decor="<?= e(implode(' ', $themeSettings['decorations'])) ?>"
  data-event-intensity="<?= e($themeSettings['intensity']) ?>"
  data-event-motion="<?= $themeSettings['motion'] ? '1' : '0' ?>"
<?php endif; ?>
>
<header class="topbar">
  <a class="brand" href="<?= e(site_home_url($me !== null)) ?>" aria-label="Accueil — <?= e(cfg('app_name')) ?>"<?= $active === 'home' ? ' aria-current="page"' : '' ?>>
    <img src="assets/favicon.svg" width="28" height="28" alt="">
    <span><strong><?= e(cfg('app_name')) ?></strong></span>
  </a>
  <?php if ($nav): ?>
  <nav class="nav" aria-label="Navigation principale">
    <?php foreach ($nav as $key => [$href, $label]): ?>
      <?php if ($key === 'progression'): ?>
      <details class="legacy-menu"><summary<?= $active === 'progression' ? ' class="selected"' : '' ?>><?= nav_symbol($key) ?><?= e($label) ?></summary><div class="legacy-menu-panel">
      <?php foreach ($progressionSpaces as $space): ?><a href="<?= e($space['home']) ?>"<?= $progressionSpace === $space ? ' aria-current="true"' : '' ?>><?= e($space['label']) ?></a><?php endforeach; ?>
      <?php if (site_feature_enabled('legion_announcements')): ?>
      <a href="annonce.php"<?= $currentPage === 'annonce.php' ? ' aria-current="page"' : '' ?>>Annonces de la légion</a>
      <?php endif; ?>
      </div></details>
      <?php else: ?>
      <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= nav_symbol($key) ?><?= e($label) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php $activityLinks = []; if ($me) foreach (["lists","raid_admin","dungeon_admin","abyss_admin","checklist_admin","journal_admin"] as $module) if (site_has_permission($me,"manage_".$module)) $activityLinks[] = $module; ?>
    <?php $botLinks = []; if ($me) foreach (['raids','dungeons','rosters','aion_news','legion_news'] as $module) if (site_has_permission($me,'bot_'.$module)) $botLinks[] = $module; ?>
    <?php if ($me && (can_open_legion_admin($me) || $activityLinks || $botLinks || site_has_permission($me,'verify_accounts') || site_has_permission($me,'manage_portal_layout') || site_has_permission($me,'manage_legion_content') || site_has_permission($me,'manage_announcements'))): ?>
      <details class="legacy-menu">
        <summary<?= in_array($active, ['admin', 'portal_admin'], true) ? ' class="selected"' : '' ?>><?= nav_symbol('admin') ?>Administration</summary>
        <div class="legacy-menu-panel">
          <?php if (can_open_legion_admin($me)): ?><a href="admin.php">Gérer la Légion</a><?php endif; ?>
          <?php if (!can_open_legion_admin($me) && site_has_permission($me,'verify_accounts')): ?><a href="verification.php">Comptes à vérifier</a><?php endif; ?>
          <?php if ($activityLinks): ?><a href="<?= e($activityLinks[0].'.php') ?>">Configurer les activités</a><?php endif; ?>
          <?php if (is_leader($me)): ?><a href="performance.php">Configurer le site</a><?php endif; ?>
          <?php if (!is_leader($me) && $botLinks): ?><a href="bot_admin.php?tab=<?= e($botLinks[0]) ?>">Bot Discord</a><?php endif; ?>
          <?php if (site_has_permission($me,'manage_legion_content')): ?><a href="legion_content.php">Contenu de la Légion</a><?php endif; ?>
          <?php if (site_has_permission($me,'manage_announcements')): ?><a href="annonce.php">Gérer les annonces</a><?php endif; ?>
          <?php if (site_has_permission($me,'manage_portal_layout') && site_feature_enabled('portal')): ?>
            <a href="portal_admin.php"<?= $active === 'portal_admin' ? ' aria-current="page"' : '' ?>>Personnaliser l’accueil</a>
          <?php endif; ?>
        </div>
      </details>
    <?php endif; ?>
  </nav>
  <?php endif; ?>
    <?php if ($me): ?>
    <div class="nav-actions">
      <?php if ($fullAccess): ?><a class="nav-help" href="documentation.php" title="Aide du RaidPlanner" aria-label="Aide du RaidPlanner"<?= $currentPage === 'documentation.php' ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9 9a3 3 0 1 1 5 2.2c-1.3.8-2 1.4-2 3"/><path d="M12 17h.01"/></svg></a><?php endif; ?>
      <details class="legacy-menu account-menu"><summary><?php if ($avatar = account_avatar_url($me)): ?><img class="nav-account-avatar" src="<?= e($avatar) ?>" alt="" width="30" height="30"><?php else: ?><?= nav_symbol('members') ?><?php endif; ?><span><?= e($me['pseudo']) ?></span></summary><div class="legacy-menu-panel"><a href="profile.php">Mon profil</a><a href="account_settings.php">Paramètres du compte</a><form method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="legacy-logout">Se déconnecter</button></form></div></details>
    </div>
    <?php endif; ?>
</header>
<main class="wrap<?= $wide ? ' wrap-wide' : '' ?><?= $active === 'home' ? ' portal-main' : '' ?><?= in_array($currentPage, ['daeva.php', 'mon_stuff.php', 'journal.php', 'raid_progress.php', 'checklist.php', 'profile.php'], true) ? ' wrap-personal' : '' ?>">
<?php if ($me && $active === 'progression' && $progressionSpace !== null): ?>
<nav class="raid-space-nav" aria-label="Activités">
<?php foreach ($progressionSpace['tabs'] as $url=>$label): ?>
<?php if (!$fullAccess && $url !== 'journal.php') continue; ?>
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

function page_footer(bool $runBackgroundTasks = true): void
{
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'home.php' && site_feature_enabled('portal') && kv_get('portal_audio_global', '1') === '1') {
        require_once __DIR__ . '/portal_media.php';
        require_once __DIR__ . '/portal_visibility.php';
        $member = current_member();
        if (portal_can_view('audio', $member)) {
            $media = array_column(portal_media_list($member !== null), null, 'kind');
            $media = ['audio' => isset($media['audio']) ? [$media['audio']] : []];
            $floatingPlayer = true;
            require __DIR__ . '/portal_media_view.php';
        }
    }
    $privacy = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'confidentialite.php' ? ' aria-current="page"' : '';
    $showThemeControl = event_theme_is_active(event_theme_settings()) || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ambiences.php';
    echo "</main>\n<footer class=\"site-footer\"><a href=\"confidentialite.php\"$privacy>Protection des données</a>";
    if ($showThemeControl) {
        echo '<button type="button" class="btn btn-ghost event-theme-motion" id="event-theme-motion" aria-pressed="false" hidden>Pause des animations festives</button>';
    }
    echo "</footer>\n</body>\n</html>\n";
    if ($runBackgroundTasks) {
        background_tasks();
    }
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

/** Onglets de l'espace officiers. */
function admin_tabs(string $active): void
{
    $pending = (int) q('SELECT COUNT(*) FROM members WHERE verifie = 0')->fetchColumn();
    $technical = in_array($active, ['performance','bot_admin','aion_admin','site_roles','stored_files','ambiences','site_features'], true);
    $activities = in_array($active, ['lists','raid_admin','dungeon_admin','abyss_admin','checklist_admin','journal_admin'], true);
    $tabs = $activities
        ? ['lists' => ['lists.php', 'Listes du site'], 'raid_admin' => ['raid_admin.php', 'Raids'], 'dungeon_admin' => ['dungeon_admin.php', 'Donjons'], 'abyss_admin' => ['abyss_admin.php', 'Abysses'], 'checklist_admin' => ['checklist_admin.php', 'Checklists'], 'journal_admin' => ['journal_admin.php', 'Journal du Daeva']]
        : ['verification' => ['verification.php', 'Comptes à vérifier' . ($pending ? ' (' . $pending . ')' : '')], 'admin' => ['admin.php', 'Accès et semaine'], 'legion_content' => ['legion_content.php', 'Contenu de la Légion']];
    if ($technical) {
        if (!($me = current_member()) || !is_leader($me)) return;
        $tabs = ['performance'=>['performance.php','Performances'], 'site_features'=>['site_features.php','Fonctionnalités'], 'bot_admin'=>['bot_admin.php','Bot Discord'], 'aion_admin'=>['aion_admin.php','API AION 2'], 'ambiences'=>['ambiences.php','Thèmes événementiels'], 'site_roles'=>['site_roles.php','Rôles du site'], 'stored_files'=>['stored_files.php','Fichiers stockés']];
    }
    echo '<nav class="tabs" aria-label="'.($technical ? 'Configurer le site' : ($activities ? 'Configurer les activités' : 'Gérer la Légion')).'">';
    foreach ($tabs as $key => [$href, $label]) {
        if ($key === 'verification' && !site_has_permission(current_member() ?? [],'verify_accounts')) continue;
        if ($key === 'admin' && !can_open_legion_admin(current_member() ?? [])) continue;
        if ($key === 'legion_content' && !site_has_permission(current_member() ?? [],'manage_legion_content')) continue;
        if ($activities && (!( $viewer = current_member()) || !site_has_permission($viewer, "manage_".$key))) continue;
        echo '<a href="' . e($href) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    echo '</nav>';
}

function nav_symbol(string $key): string
{
    $paths = ['home'=>'<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10M10 20v-6h4v6"/>','rosters'=>'<circle cx="9" cy="7" r="3"/><path d="M2 21v-3a7 7 0 0 1 14 0v3M16 4a3 3 0 0 1 0 6m2 3a5 5 0 0 1 4 5v3"/>','progression'=>'<path d="M3 20V4m0 16h18M7 15l5-5 4 3 5-7"/>','rooms'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M15 12h1"/>','war'=>'<path d="m4 3 17 17M20 3 3 20M3 15l6 6m6-6 6 6"/>','members'=>'<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>','admin'=>'<path d="m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6zM8 12l3 3 5-6"/>'];
    return isset($paths[$key]) ? '<svg class="nav-symbol" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">'.$paths[$key].'</svg>' : '';
}
