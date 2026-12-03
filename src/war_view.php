<?php
declare(strict_types=1);

const WAR_DAY_NAMES = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

function war_character_avatar(array $c, int $size): string
{
    return '<span class="character-avatar character-avatar-' . $size . '">' . class_icon($c['classe'] ?? null, $size, 'character-avatar-fallback')
        . '<span class="character-emblem"><b>' . e($c['aion_level'] ?? '') . '</b></span></span>';
}

function war_title(array $war): string
{
    return 'War du ' . fmt_dt($war['starts_at']);
}

/** « chaque jeudi et samedi à 21:00 » d'après war_schedule. */
function war_schedule_text(): string
{
    $byTime = [];
    foreach ((array) cfg('war_schedule') as $entry) {
        [$day, $time] = array_values((array) $entry) + [null, null];
        if (isset(WAR_DAY_NAMES[(int) $day])) $byTime[(string) $time][] = WAR_DAY_NAMES[(int) $day];
    }
    $parts = [];
    foreach ($byTime as $time => $days) $parts[] = names_list($days) . ' à ' . $time;
    return $parts ? 'chaque ' . implode(', et chaque ', $parts) : '';
}

/** Phase d'une war en une ligne, avec compte à rebours avant le début. */
function war_phase_html(array $war): string
{
    return match (war_phase($war)) {
        'upcoming'  => '<span data-deadline="' . (int) $war['starts_at'] . '">Début dans <b data-left>' . e(fmt_left((int) $war['starts_at'] - time())) . '</b></span>',
        'live'      => '<span class="war-live">En cours</span>',
        'past'      => '<span>Terminée</span>',
        'cancelled' => '<span class="war-cancelled">Annulée</span>',
    };
}

/** CP lu en jeu (ou saisi), « 190,5k ». */
function war_cp_html(mixed $cp): string
{
    return ($cp === null || $cp === '') ? '<span class="war-cp war-cp-none" title="CP inconnu">–</span>'
        : '<span class="war-cp" title="CP">' . e(fmt_cp($cp)) . '</span>';
}

/** CP moyen d'une liste de joueurs (ceux dont le CP est connu). */
function war_avg_cp(array $players): ?int
{
    $cps = array_filter(array_map(fn($p) => $p['cp'] ?? null, $players), fn($v) => $v !== null && $v !== '');
    return $cps ? (int) round(array_sum($cps) / count($cps)) : null;
}

function war_status_badge(?string $status): string
{
    return isset(WAR_STATUS_BADGES[$status]) ? '<span class="badge war-st war-st-' . e($status) . '">' . e(WAR_STATUS_BADGES[$status]) . '</span>' : '';
}

/** Page de liste : wars à venir et en cours, puis les dernières passées. */
function render_war_index(array $me): void
{
    [$current, $past] = wars_for_index();
    $counts = war_counts_for(array_map(fn($w) => (int) $w['id'], array_merge($current, $past)));
    $mine = [];
    foreach (q('SELECT war_id, status FROM war_signups WHERE member_id = ?', [$me['id']])->fetchAll() as $r) $mine[(int) $r['war_id']] = $r['status'];

    if (!$current) {
        echo '<div class="empty"><p>Aucune war prévue pour le moment.</p></div>';
    } else {
        echo '<div class="war-index-heading"><h2>Prochaines wars</h2><span>' . e(plural(count($current), 'événement')) . '</span></div><div class="war-list war-index-list">';
        $months = ['JANV', 'FÉVR', 'MARS', 'AVR', 'MAI', 'JUIN', 'JUIL', 'AOÛT', 'SEPT', 'OCT', 'NOV', 'DÉC'];
        $days = ['LUN', 'MAR', 'MER', 'JEU', 'VEN', 'SAM', 'DIM'];
        // Pictos SVG dessinés dans leur cercle : centrage exact, quelle que soit la police (les glyphes ✓ ◷ ? ▤ × étaient décalés).
        $stats = [
            'present' => ['<path d="M5 8.3l2.1 2.1 4-4.5"/>', 'Présents'],
            'late' => ['<path d="M8 4.6V8l2.3 1.5"/>', 'Retards'],
            'tentative' => ['<path d="M6.2 6.3a1.85 1.85 0 1 1 2.7 1.65c-.55.3-.9.7-.9 1.3v.25"/><circle class="war-stat-dot" cx="8" cy="11.35" r=".75"/>', 'Provisoires'],
            'bench' => ['<path d="M5.2 5.4v5.4M10.8 5.4v5.4M5.2 5.4h5.6M4.3 8.4h7.4"/>', 'Banc'],
            'absent' => ['<path d="M5.7 5.7l4.6 4.6M10.3 5.7l-4.6 4.6"/>', 'Absents'],
        ];
        foreach ($current as $w) {
            $id = (int) $w['id'];
            $c = $counts[$id];
            $my = $mine[$id] ?? null;
            $d = local_dt((int) $w['starts_at']);
            $day = (int) $d->format('N');
            echo '<a class="war-card war-index-card' . ((int) $w['cancelled'] ? ' is-cancelled' : '') . '" href="war.php?w=' . $id . '">'
                . '<div class="war-index-top"><div class="war-calendar"><span>' . e($days[$day - 1]) . '</span><strong>' . e($d->format('j')) . '</strong><span>' . e($months[(int) $d->format('n') - 1]) . '</span></div>'
                . '<div class="war-card-main"><h2>War du ' . e(WAR_DAY_NAMES[$day]) . '</h2><p class="war-index-time">◷ ' . e($d->format('H\hi')) . '</p><p class="meta">' . war_phase_html($w) . '</p>'
                . ($w['message'] ? '<p class="war-card-msg">' . e($w['message']) . '</p>' : '') . '</div>'
                . '<div class="war-card-side">'
                . ($my ? '<span class="war-my war-my-' . e($my) . '">' . e(WAR_STATUSES[$my]) . '</span>' : ((int) $w['cancelled'] ? '' : '<span class="war-my war-my-none">Pas encore répondu</span>'))
                . '<span class="war-index-pub">' . ($w['published_at'] ? 'Compo publiée' : 'Compo non publiée') . '</span><span class="war-index-cta">Voir la war ›</span></div></div><div class="war-index-stats">';
            foreach ($stats as $key => [$symbol, $label]) {
                echo '<div class="war-index-stat war-index-stat-' . e($key) . '"><strong><svg class="war-stat-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="7.1"/>' . $symbol . '</svg>' . (int) $c[$key] . '</strong><span>' . e($label) . '</span></div>';
            }
            echo '</div></a>';
        }
        echo '</div>';
    }

    if ($past) {
        echo '<h2 class="section-title">Wars passées</h2><ul class="war-past">';
        foreach ($past as $w) {
            $c = $counts[(int) $w['id']];
            $my = $mine[(int) $w['id']] ?? null;
            echo '<li><a href="war.php?w=' . (int) $w['id'] . '">' . e(ucfirst(fmt_dt($w['starts_at']))) . '</a>'
                . '<span class="muted">' . ((int) $w['cancelled'] ? 'Annulée' : plural($c['in'], 'inscrit')) . '</span>'
                . ($my ? '<span class="muted">Ta réponse : ' . e(WAR_STATUSES[$my]) . '</span>' : '') . '</li>';
        }
        echo '</ul>';
    }
}

/** Formulaire de réponse du membre connecté (hors de la zone rafraîchie, pour ne pas perdre son choix). */
function war_arrival_html(array $s): string
{
    return !empty($s['arrival_time']) ? '<span class="war-arrival">' . e(str_replace(':', 'h', $s['arrival_time'])) . '</span>' : '';
}

function war_arrival_select(array $war, ?string $selected = null): string
{
    $html = '<label class="war-arrival-choice">Heure de présence<select name="arrival_time"><option value="">À préciser</option>';
    foreach (war_arrival_options($war) as $hour) $html .= '<option value="' . e($hour) . '"' . ($selected === $hour ? ' selected' : '') . '>' . e(str_replace(':', 'h', $hour)) . '</option>';
    return $html . '</select></label>';
}

function render_war_answer(array $war, array $me): void
{
    $s = war_signup_of((int) $war['id'], (int) $me['id']);
    $characters = character_choices($me);
    $selected = (int) ($s['character_id'] ?? 0);
    if (!isset($characters[$selected])) $selected = array_key_first($characters);
    ?>
  <section class="panel war-answer" aria-labelledby="answer-title">
    <h2 id="answer-title">Ta réponse
      <?php if ($s): ?><span class="war-my war-my-<?= e($s['status']) ?>"><?= e(WAR_STATUSES[$s['status']]) ?></span>
      <?php else: ?><span class="war-my war-my-none">Pas encore répondu</span><?php endif; ?>
    </h2>
    <form method="post" action="war.php?w=<?= (int) $war['id'] ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="signup">
      <fieldset class="war-character-field">
        <legend>Choisir ton personnage</legend>
        <div class="war-character-list">
          <?php foreach ($characters as $cid => $c): $role = war_role_for_class($c['classe']); ?>
            <label class="war-character-card">
              <input type="radio" name="character_id" value="<?= (int) $cid ?>" <?= $selected === $cid ? 'checked' : '' ?>>
              <?= war_character_avatar($c, 64) ?>
              <span class="war-character-info">
                <small><?= $cid === 0 ? '★ Principal' : 'Secondaire' ?></small>
                <strong><?= e($c['character_name']) ?></strong>
                <span><?= e($c['classe']) ?> · <span class="<?= e(role_class($role)) ?>"><?= e($role) ?></span></span>
                <small>GS <?= e(fmt_gs($c['gs'] ?? null)) ?> · CP <?= e(fmt_cp($c['cp'] ?? null)) ?></small>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="war-status-btns">
        <?php foreach (WAR_STATUSES as $key => $label): ?>
          <button class="btn war-btn war-btn-<?= e($key) ?><?= ($s['status'] ?? '') === $key ? ' is-current' : '' ?>" type="submit" name="status" value="<?= e($key) ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>
      <?php if (($s['status'] ?? '') === 'present'): ?>
        <div class="war-answer-hours" role="group" aria-label="Heure de présence">
          <span class="war-hour-icon" title="Heure de présence" aria-hidden="true">◷</span>
          <?php foreach (war_arrival_options($war) as $hour): $active = ($s['arrival_time'] ?? null) === $hour; ?>
            <button type="submit" name="arrival_time" value="<?= e($hour) ?>" class="btn war-hour-btn<?= $active ? ' is-current' : '' ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>"><?= e(str_replace(':', 'h', $hour)) ?></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p class="hint">Clique sur ta réponse ; tu peux la changer jusqu'à la fin de la war. Si ta classe est fausse, corrige-la dans Mon profil.</p>
    </form>
  </section>
    <?php
}

/** Zone rafraîchie en direct : message, outils des officiers, compo, réponses. */
function render_war_live(array $war, array $me): void
{
    $id = (int) $war['id'];
    $manage = can_manage_war($me);
    $signups = war_signups($id);
    $byMember = [];
    foreach ($signups as $s) $byMember[(int) $s['member_id']] = $s;
    $layout = war_layout($id);
    $published = (bool) $war['published_at'];

    $counts = war_counts($signups);
    echo '<div class="war-counts">';
    foreach (['in' => 'Inscrits', 'present' => 'Présents', 'late' => 'En retard', 'tentative' => 'Provisoires', 'bench' => 'Banc', 'absent' => 'Absents'] as $key => $label) {
        echo '<div class="war-count war-count-' . e($key) . '"><strong>' . (int) $counts[$key] . '</strong><span>' . e($label) . '</span></div>';
    }
    echo '</div>';
    if ($war['message']) echo '<p class="war-message">' . nl2br(e($war['message'])) . '</p>';
    if ($manage) render_war_tools($war, $signups, $me);

    if ($manage) {
        render_war_board($war, $layout, $byMember, $me, true);
    } elseif (!(int) $war['cancelled']) {
        $mine = $layout['placed'][(int) $me['id']] ?? null;
        $s = $byMember[(int) $me['id']] ?? null;
        echo '<section class="war-mine">';
        if (!$published) {
            echo '<p class="muted">La compo n\'est pas encore publiée. Tu verras ici ta troupe et ton groupe dès que les officiers l\'auront publiée.</p>';
        } elseif ($mine) {
            echo '<p>Ta place : <strong>' . e($mine['troop']) . ' · Groupe ' . (int) $mine['group'] . '</strong></p>';
        } elseif ($s && $s['status'] !== 'absent') {
            echo '<p>Tu n\'es pas placé·e dans la compo pour l\'instant.</p>';
        } else {
            echo '<p class="muted">Réponds présent pour être placé·e dans une troupe.</p>';
        }
        echo '</section>';
        if ($published) render_war_board($war, $layout, $byMember, $me, false);
    }
    render_war_summary($war, $signups, $manage);
}

function render_war_tools(array $war, array $signups, array $me): void
{
    $id = (int) $war['id'];
    $prev = war_previous_with_places($war);
    $members = q('SELECT id, pseudo FROM members ORDER BY pseudo COLLATE NOCASE')->fetchAll();
    $answers = [];
    foreach ($signups as $s) $answers[(int) $s['member_id']] = WAR_STATUSES[$s['status']];
    ?>
  <section class="panel war-tools" aria-label="Outils des officiers">
    <div class="war-tools-row">
      <p class="war-pub"><?= $war['published_at']
          ? '<span class="badge badge-aether">Compo publiée</span> <span class="muted small">depuis ' . e(fmt_when($war['published_at'])) . ' : les membres voient leur place et les changements en direct.</span>'
          : '<span class="badge badge-muted">Compo pas publiée</span> <span class="muted small">Les membres ne voient que les réponses.</span>' ?></p>
      <form method="post" data-ajax><?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="on" value="<?= $war['published_at'] ? '0' : '1' ?>">
        <button class="btn <?= $war['published_at'] ? 'btn-ghost' : 'btn-gold' ?>" type="submit"><?= $war['published_at'] ? 'Masquer la compo' : 'Publier la compo' ?></button></form>
    </div>
    <div class="war-tools-row">
      <?php if ($prev): ?>
        <form method="post" data-ajax data-confirm="Remplacer les troupes de cette war par la compo du <?= e(fmt_dt($prev['starts_at'])) ?> ? Les joueurs qui n'ont pas répondu à cette war laissent leur place vide.">
          <?= csrf_field() ?><input type="hidden" name="action" value="copy_previous"><button class="mini" type="submit">Reprendre la compo du <?= e(fmt_dt($prev['starts_at'])) ?></button></form>
      <?php endif; ?>
      <form method="post" data-ajax data-confirm="Remettre tous les joueurs dans « À placer » ? Les troupes et les groupes restent."><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="mini" type="submit">Tout remettre à placer</button></form>
      <details class="war-pop">
        <summary class="mini">Horaires de présence</summary>
        <form method="post" data-ajax class="war-pop-body"><?= csrf_field() ?><input type="hidden" name="action" value="arrival_options">
          <label>Horaires séparés par des virgules<input name="arrival_options" value="<?= e($war['arrival_options']) ?>" required maxlength="100"></label>
          <button class="mini" type="submit">Enregistrer</button>
        </form>
      </details>
      <details class="war-pop">
        <summary class="mini">Message</summary>
        <form method="post" data-ajax class="war-pop-body"><?= csrf_field() ?><input type="hidden" name="action" value="message">
          <label for="f-war-msg" class="small muted">Affiché en haut de la war, pour tout le monde</label>
          <textarea id="f-war-msg" name="message" rows="2" maxlength="300"><?= e($war['message']) ?></textarea>
          <button class="mini" type="submit">Enregistrer</button></form>
      </details>
      <details class="war-pop">
        <summary class="mini">Répondre pour un membre</summary>
        <form method="post" data-ajax class="war-pop-body"><?= csrf_field() ?><input type="hidden" name="action" value="signup_for">
          <label for="f-war-member" class="small muted">Pour quelqu'un qui a répondu sur Discord, par exemple</label>
          <select name="member_id" id="f-war-member" required>
            <option value="">Choisis un membre</option>
            <?php foreach ($members as $m): ?>
              <option value="<?= (int) $m['id'] ?>"><?= e($m['pseudo']) ?><?= isset($answers[(int) $m['id']]) ? ' (' . e($answers[(int) $m['id']]) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <?= war_arrival_select($war) ?>
          <span class="war-status-btns">
            <?php foreach (WAR_STATUSES as $key => $label): ?><button class="mini war-btn-<?= e($key) ?>" type="submit" name="status" value="<?= e($key) ?>"><?= e($label) ?></button><?php endforeach; ?>
          </span>
        </form>
      </details>
      <form method="post" data-ajax data-confirm="<?= (int) $war['cancelled'] ? 'Rétablir cette war ?' : 'Annuler cette war ? Les membres ne pourront plus répondre.' ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="on" value="<?= (int) $war['cancelled'] ? '0' : '1' ?>">
        <button class="mini<?= (int) $war['cancelled'] ? '' : ' mini-danger' ?>" type="submit"><?= (int) $war['cancelled'] ? 'Rétablir la war' : 'Annuler la war' ?></button></form>
    </div>
    <?php if (discord_enabled()): $link = discord_message_link($war); ?>
      <div class="war-tools-row war-discord">
        <p class="war-pub"><?= $link
            ? '<span class="badge badge-aether">Discord</span> <a href="' . e($link) . '" target="_blank" rel="noopener">Message de la war</a> <span class="muted small">mis à jour tout seul</span>'
            : '<span class="badge badge-muted">Discord</span> <span class="muted small">Pas encore postée' . ((int) dcfg('auto_post_hours') > 0 ? ' : le bot la postera ' . (int) dcfg('auto_post_hours') . ' h avant.' : '.') . '</span>' ?></p>
        <form method="post" data-ajax<?= $link ? ' data-confirm="Poster un nouveau message pour cette war ? L\'ancien ne sera plus mis à jour (supprime-le sur Discord)."' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="action" value="discord_post"><button class="mini" type="submit"><?= $link ? 'Republier sur Discord' : 'Publier sur Discord' ?></button></form>
      </div>
      <?php if ($war['discord_error']): ?><p class="flash flash-error small">Discord : <?= e($war['discord_error']) ?></p><?php endif; ?>
    <?php endif; ?>
    <?php if ($war['updated_by']): ?><p class="muted small war-last">Dernier changement : <?= e($war['updated_by']) ?>, <?= e(fmt_ago($war['updated_at'])) ?>.</p><?php endif; ?>
  </section>
    <?php
}

/** Troupes et groupes. $edit : outils et glisser-déposer des officiers ; sinon lecture seule. */
function render_war_board(array $war, array $layout, array $byMember, array $me, bool $edit): void
{
    $placed = $layout['placed'];
    echo '<div class="war-board' . ($edit ? ' war-editing' : '') . '"' . ($edit ? ' data-editor' : '') . '>';
    if ($edit) render_war_pool($byMember, $placed, $war);
    echo '<div class="war-troops">';
    if (!$layout['troops']) echo '<p class="empty">Aucune troupe. Ajoute-en une pour commencer.</p>';
    $tcount = count($layout['troops']);
    $roles = war_roles_order();
    $roleIcons = [];
    foreach ($roles as $role) $roleIcons[$role] = role_icon($role, 18);
    foreach ($layout['troops'] as $ti => $t) {
        $cap = array_sum(array_map(fn($g) => (int) $g['size'], $t['groups']));
        $filled = array_sum(array_map(fn($g) => count($g['slots']), $t['groups']));
        $tid = (int) $t['id'];
        $inTroop = [];
        foreach ($t['groups'] as $g) foreach ($g['slots'] as $mid) if (isset($byMember[$mid])) $inTroop[] = $byMember[$mid];
        $avg = war_avg_cp($inTroop);
        echo '<section class="war-troop"><header class="war-troop-head"><h2><span>' . e($t['name']) . '</span> <small>' . $filled . '/' . $cap
            . ($avg ? ' · CP moyen ' . e(fmt_cp($avg)) : '') . '</small></h2>';
        if ($edit) {
            echo '<div class="war-tools-inline">'
                . '<details class="war-pop"><summary class="mini" title="Renommer la troupe">Renommer</summary>'
                . '<form method="post" data-ajax class="war-pop-body">' . csrf_field() . '<input type="hidden" name="action" value="troop_rename"><input type="hidden" name="troop_id" value="' . $tid . '">'
                . '<input name="name" value="' . e($t['name']) . '" maxlength="40" required aria-label="Nom de la troupe"><button class="mini" type="submit">OK</button></form></details>'
                . ($ti > 0 ? war_mini_form('troop_move', ['troop_id' => $tid, 'dir' => -1], '↑', 'Monter la troupe') : '')
                . ($ti < $tcount - 1 ? war_mini_form('troop_move', ['troop_id' => $tid, 'dir' => 1], '↓', 'Descendre la troupe') : '')
                . war_mini_form('group_add', ['troop_id' => $tid], '+ Groupe', 'Ajouter un groupe')
                . war_mini_form('troop_delete', ['troop_id' => $tid], 'Supprimer', 'Supprimer la troupe', 'Supprimer « ' . $t['name'] . ' » ? Ses joueurs repassent dans « À placer ».', true)
                . '</div>';
        }
        echo '</header><div class="war-troop-roles">';
        $roleCounts = array_count_values(array_column($inTroop, 'role'));
        foreach (array_unique(array_merge($roles, array_keys($roleCounts))) as $role) {
            echo '<span class="war-role-count ' . e(role_class($role)) . '" title="' . e($role) . '">' . ($roleIcons[$role] ?? '') . '<span>' . e($role) . '</span> <b>' . (int) ($roleCounts[$role] ?? 0) . '</b></span>';
        }
        echo '</div><div class="war-groups">';
        foreach ($t['groups'] as $g) {
            $gid = (int) $g['id'];
            echo '<section class="war-group"><header><h3>Groupe ' . (int) $g['number'] . ' <small>' . count($g['slots']) . '/' . (int) $g['size'] . '</small></h3>';
            if ($edit) {
                echo '<div class="war-group-tools">'
                    . war_mini_form('group_resize', ['group_id' => $gid, 'delta' => -1], '−', 'Une place de moins', null, false, 'icon-btn')
                    . war_mini_form('group_resize', ['group_id' => $gid, 'delta' => 1], '+', 'Une place de plus', null, false, 'icon-btn')
                    . war_mini_form('group_delete', ['group_id' => $gid], '×', 'Supprimer le groupe', 'Supprimer le groupe ' . (int) $g['number'] . ' ? Ses joueurs repassent dans « À placer ».', true, 'icon-btn')
                    . '</div>';
            }
            echo '</header><ol class="war-slots">';
            for ($i = 0; $i < (int) $g['size']; $i++) {
                $mid = $g['slots'][$i] ?? null;
                $s = $mid ? ($byMember[$mid] ?? null) : null;
                if ($mid && $s) {
                    $isMe = $mid === (int) $me['id'];
                    echo '<li class="war-slot ' . e(role_class($s['role'])) . ($isMe ? ' is-me' : '') . ($edit ? ' pickable' : '') . '"'
                        . ' data-group="' . $gid . '" data-slot="' . $i . '"' . ($edit ? ' data-member="' . $mid . '" draggable="true"' : '')
                        . ' title="' . e($s['pseudo'] . ' · ' . $s['classe'] . ' · ' . $s['role'] . ' · CP ' . fmt_cp($s['cp']) . ' · ' . WAR_STATUSES[$s['status']]) . '">'
                        . war_character_avatar($s, 22) . '<span class="war-chip-info"><span class="war-name">' . e($s['character_name']??$s['pseudo']) . '</span>'
                        . '<span class="war-chip-meta">' . war_status_badge($s['status']) . war_arrival_html($s) . war_cp_html($s['cp']) . '</span></span></li>';
                } else {
                    echo '<li class="war-slot war-slot-empty" data-group="' . $gid . '" data-slot="' . $i . '"><span class="sr">Place libre</span></li>';
                }
            }
            echo '</ol></section>';
        }
        echo '</div></section>';
    }
    if ($edit) {
        echo '<p class="war-add-troop">' . war_mini_form('troop_add', [], 'Ajouter une troupe de ' . WAR_TROOP_PLAYERS, 'Ajouter une troupe') . '</p>';
    }
    echo '</div></div>';
}

/** Petit formulaire d'un bouton, envoyé sans recharger la page. */
function war_mini_form(string $action, array $fields, string $label, string $title, ?string $confirm = null, bool $danger = false, string $cls = 'mini'): string
{
    $h = '<form method="post" data-ajax' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="' . e($cls) . ($danger ? ' mini-danger' : '') . '" type="submit" title="' . e($title) . '" aria-label="' . e($title) . '">' . e($label) . '</button></form>';
}

/** Tri : banc à la fin, puis CP décroissant (CP inconnu en dernier), puis pseudo. */
function war_cmp_cp(array $a, array $b): int
{
    return [$a['status'] === 'bench', $a['cp'] === null, -(int) $a['cp'], mb_strtolower($a['pseudo'])]
       <=> [$b['status'] === 'bench', $b['cp'] === null, -(int) $b['cp'], mb_strtolower($b['pseudo'])];
}

/** Joueurs inscrits pas encore placés, par rôle ; on y dépose un joueur pour le sortir de sa troupe. */
function render_war_pool(array $byMember, array $placed, array $war): void
{
    $todo = array_filter($byMember, fn($s) => in_array($s['status'], WAR_PLACEABLE, true) && !isset($placed[(int) $s['member_id']]));
    usort($todo, 'war_cmp_cp');
    $byRole = [];
    foreach ($todo as $s) $byRole[$s['role']][] = $s;
    $roles = war_roles_order();
    echo '<aside class="war-pool" data-pool-drop aria-label="Joueurs à placer"><h2>À placer <small>' . count($todo) . '</small></h2>' . '<label class="war-arrival-choice">Disponibles à<select data-war-hour><option value="">Tous</option>' . implode('', array_map(fn($h) => '<option value="' . e($h) . '">' . e(str_replace(':', 'h', $h)) . '</option>', war_arrival_options($war))) . '</select></label>'
        . '<p class="hint">Glisse un joueur sur une place, ou clique sur lui puis sur la place. Sur une place occupée, les deux échangent. Pour sortir un joueur de sa troupe, lâche-le ici ou n\'importe où hors des groupes.</p>';
    if (!$todo) echo '<p class="muted small">Tous les inscrits sont placés.</p>';
    foreach ($roles as $role) {
        if (empty($byRole[$role])) continue;
        echo '<h3 class="' . e(role_class($role)) . '">' . role_icon($role, 18) . e($role) . ' <small>' . count($byRole[$role]) . '</small></h3><ul class="war-chips">';
        foreach ($byRole[$role] as $s) {
            echo '<li class="war-chip ' . e(role_class($s['role'])) . ' pickable" data-arrival="' . e($s['arrival_time'] ?? '') . '" data-member="' . (int) $s['member_id'] . '" draggable="true" title="' . e($s['classe']) . '">'
                . war_character_avatar($s, 22) . '<span class="war-chip-info"><span class="war-name">' . e($s['character_name']??$s['pseudo']) . '</span>' . '<span class="war-chip-meta">' . war_status_badge($s['status']) . war_arrival_html($s) . war_cp_html($s['cp']) . '</span></span></li>';
        }
        echo '</ul>';
    }
    echo '</aside>';
}

/** Réponses façon Raid-Helper : colonnes par rôle, puis banc, absents (et sans réponse pour les officiers). */
function render_war_summary(array $war, array $signups, bool $manage): void
{
    $c = war_counts($signups);
    $byRole = [];
    $bench = [];
    $absent = [];
    usort($signups, 'war_cmp_cp');
    foreach ($signups as $s) {
        if ($s['status'] === 'bench') $bench[] = $s;
        elseif ($s['status'] === 'absent') $absent[] = $s;
        else $byRole[$s['role']][] = $s;
    }
    $roles = war_roles_order();
    $name = fn($s) => '<li title="' . e($s['classe']) . '">' . war_character_avatar($s, 20) . '<span>' . e($s['character_name']??$s['pseudo']) . '</span>' . war_status_badge($s['status']) . war_arrival_html($s) . war_cp_html($s['cp']) . '</li>';
    echo '<section class="war-summary"><h2>Réponses <small>' . plural($c['in'], 'inscrit') . ($c['bench'] ? ' (+' . $c['bench'] . ' au banc)' : '')
        . ($c['late'] ? ' · ' . $c['late'] . ' en retard' : '') . ($c['tentative'] ? ' · ' . plural($c['tentative'], 'provisoire') : '') . '</small></h2>';
    if (!$signups) echo '<p class="muted">Personne n\'a encore répondu.</p>';
    echo '<div class="war-roles">';
    foreach ($roles as $role) {
        if (empty($byRole[$role])) continue;
        $avg = war_avg_cp($byRole[$role]);
        echo '<div class="war-role ' . e(role_class($role)) . '"><h3>' . e($role) . ' <b>' . count($byRole[$role]) . ($avg ? ' · CP moyen ' . e(fmt_cp($avg)) : '') . '</b></h3><ul class="war-names">'
            . implode('', array_map($name, $byRole[$role])) . '</ul></div>';
    }
    echo '</div>';
    $line = fn(string $label, array $list) => $list ? '<div class="war-line"><h3>' . e($label) . ' <b>' . count($list) . '</b></h3><ul class="war-names war-names-inline">'
        . implode('', array_map($name, $list)) . '</ul></div>' : '';
    echo $line('Banc', $bench) . $line('Absents', $absent);
    if ($manage) {
        $none = war_no_answer((int) $war['id']);
        if ($none) {
            echo '<details class="war-noanswer" data-keep="noanswer"><summary>Pas encore répondu <b>' . count($none) . '</b></summary><ul class="war-names war-names-inline">'
                . implode('', array_map(fn($m) => '<li>' . class_icon($m['classe'], 20) . '<span>' . e($m['pseudo']) . '</span></li>', $none)) . '</ul></details>';
        }
    }
    echo '</section>';
}
