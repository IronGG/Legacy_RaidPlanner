<?php
declare(strict_types=1);

require_once __DIR__ . '/portal_recruitment.php';

function portal_labels(): array
{
    return [
        'presentation' => 'Présentation de la légion',
        'reglement' => 'Règlement',
        'actualites' => 'Actualités de la légion',
        'recrutement' => 'Recrutement',
    ];
}

function portal_blocks(bool $drafts): array
{
    $columns = $drafts
        ? 'block_key, draft_title AS title, draft_body AS body, revision'
        : 'block_key, published_title AS title, published_body AS body';
    $filter = $drafts ? '' : ' WHERE published_title IS NOT NULL';
    return q('SELECT ' . $columns . ' FROM portal_blocks' . $filter)
        ->fetchAll(PDO::FETCH_ASSOC | PDO::FETCH_UNIQUE);
}

const PORTAL_ANNOUNCEMENTS_PREFIX = 'legacy-announcements:';

function portal_announcements(string $body): array
{
    if (str_starts_with($body, PORTAL_ANNOUNCEMENTS_PREFIX)) {
        $items = json_decode(substr($body, strlen(PORTAL_ANNOUNCEMENTS_PREFIX)), true);
        if (!is_array($items) || !array_is_list($items) || count($items) > 100) {
            throw new InvalidArgumentException('Liste des annonces invalide.');
        }
    } else {
        $items = preg_split('/\R\h*\R/u', trim($body), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    $announcements = [];
    foreach ($items as $item) {
        if (is_string($item)) {
            $item = ['title' => '', 'body' => $item];
        }
        if (!is_array($item) || !is_string($item['title'] ?? null) || !is_string($item['body'] ?? null)
            || mb_strlen($item['title']) > 120) {
            throw new InvalidArgumentException('Titre ou texte d’annonce invalide.');
        }
        $title = trim($item['title']);
        $text = trim($item['body']);
        if ($text === '' && $title === '') {
            continue;
        }
        $firstLine = preg_split('/\R/u', $text, 2)[0] ?? $text;
        if ($title === '') {
            $title = mb_strimwidth($firstLine, 0, 100, '…');
        }
        $announcement = ['title' => $title, 'body' => $text];
        if (is_string($item['id'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $item['id'])) {
            $announcement['id'] = $item['id'];
        }
        $announcements[] = $announcement;
    }
    return $announcements;
}

function portal_announcement_id(array $announcement): string
{
    return $announcement['id'] ?? hash('sha256', $announcement['title'] . "\0" . $announcement['body']);
}

function portal_change_announcement(mixed $action, array $input): string
{
    if (!in_array($action, ['publish', 'edit', 'delete'], true)) {
        throw new InvalidArgumentException('Action inconnue.');
    }
    $entry = $id = null;
    if ($action !== 'delete') {
        $title = $input['title'] ?? null;
        $body = $input['body'] ?? null;
        if (!is_string($title) || !is_string($body) || !mb_check_encoding($title, 'UTF-8')
            || !mb_check_encoding($body, 'UTF-8') || trim($title) === '' || trim($body) === ''
            || mb_strlen($title) > 120 || mb_strlen($body) > 12000) {
            throw new InvalidArgumentException('Renseigne un titre et un texte valides.');
        }
        $entry = ['title' => trim($title), 'body' => trim($body)];
    }
    if ($action !== 'publish') {
        $id = $input['announcement_id'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{64}\z/D', $id)) {
            throw new InvalidArgumentException('Annonce invalide.');
        }
    }

    return tx(static function () use ($action, $entry, $id): string {
        if (!site_feature_enabled('legion_announcements')) {
            throw new InvalidArgumentException('Les annonces de la Légion sont désactivées.');
        }
        $current = q("SELECT * FROM portal_blocks WHERE block_key='actualites'")->fetch();
        $published = $current['published_body'] ?? '';
        $items = portal_announcements($published);
        if ($action === 'publish') {
            $id = bin2hex(random_bytes(32));
            array_unshift($items, $entry + ['id' => $id]);
        } else {
            $index = array_search($id, array_map('portal_announcement_id', $items), true);
            if ($index === false) {
                throw new InvalidArgumentException('Cette annonce a déjà été retirée.');
            }
            if ($action === 'edit') {
                $items[$index] = $entry + ['id' => $id];
            } else {
                array_splice($items, $index, 1);
            }
        }

        $encoded = $items ? PORTAL_ANNOUNCEMENTS_PREFIX . json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        if ($action !== 'delete' && (count($items) > 100 || mb_strlen($encoded) > 12000)) {
            throw new InvalidArgumentException('La liste atteint sa limite. Retire une ancienne annonce avant de publier.');
        }
        $title = $current['published_title'] ?? portal_labels()['actualites'];
        $draft = $current['draft_body'] ?? '';
        $draftBody = $draft === $published ? $encoded : $draft;
        $draftTitle = $current['draft_title'] ?? $title;
        q("INSERT INTO portal_blocks (block_key,draft_title,draft_body,published_title,published_body,revision)
           VALUES ('actualites',?,?,?,?,1)
           ON CONFLICT(block_key) DO UPDATE SET draft_title=excluded.draft_title, draft_body=excluded.draft_body,
               published_title=excluded.published_title, published_body=excluded.published_body, revision=portal_blocks.revision+1",
            [$draftTitle,$draftBody,$title,$encoded]);
        bot_portal_change_legion($action, $id, $entry);
        return match ($action) {
            'publish' => 'Annonce publiée.',
            'edit' => 'Annonce modifiée.',
            'delete' => 'Annonce supprimée.',
        };
    });
}

function portal_save(array $input): string
{
    $key = $input['block'] ?? null;
    $action = $input['action'] ?? null;
    $revision = $input['revision'] ?? null;
    $title = $input['title'] ?? null;
    $body = $input['body'] ?? null;
    if (!is_string($key) || !isset(portal_labels()[$key])
        || !in_array($action, ['draft', 'publish', 'unpublish'], true)
        || !is_string($revision) || !ctype_digit($revision)
        || !is_string($title) || !is_string($body)
        || !mb_check_encoding($title, 'UTF-8') || !mb_check_encoding($body, 'UTF-8')
        || mb_strlen($title) > 120 || mb_strlen($body) > 12000) {
        throw new InvalidArgumentException('Données du bloc invalides.');
    }
    $title = trim($title);
    $body = trim($body);
    if ($key === 'actualites' && $action !== 'unpublish' && str_starts_with($body, PORTAL_ANNOUNCEMENTS_PREFIX)) {
        $announcements = portal_announcements($body);
        $body = $announcements ? PORTAL_ANNOUNCEMENTS_PREFIX . json_encode($announcements, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : '';
    }
    $priorities = $key === 'recrutement' && $action !== 'unpublish'
        ? portal_recruitment_validate($input['priorities'] ?? []) : null;
    if ($action === 'publish' && ($title === '' || ($key !== 'actualites' && $body === '' && !$priorities))) {
        throw new InvalidArgumentException('Renseigne le titre et le contenu avant de publier.');
    }

    return tx(function () use ($key, $action, $revision, $title, $body, $priorities): string {
        $current = q('SELECT * FROM portal_blocks WHERE block_key = ?', [$key])->fetch();
        $savedRevision = (int) ($current['revision'] ?? 0);
        if ($revision !== (string) $savedRevision) {
            throw new InvalidArgumentException('Ce bloc a été modifié. Recharge la page avant de réessayer.');
        }
        $publishedTitle = $current['published_title'] ?? null;
        $publishedBody = $current['published_body'] ?? null;
        if ($action === 'publish') {
            $publishedTitle = $title;
            $publishedBody = $body;
        } elseif ($action === 'unpublish') {
            $publishedTitle = $publishedBody = null;
            $title = $current['draft_title'] ?? '';
            $body = $current['draft_body'] ?? '';
        }
        q(
            'INSERT INTO portal_blocks (block_key, draft_title, draft_body, published_title, published_body, revision)
             VALUES (?, ?, ?, ?, ?, ?)
             ON CONFLICT(block_key) DO UPDATE SET draft_title = excluded.draft_title, draft_body = excluded.draft_body,
                 published_title = excluded.published_title, published_body = excluded.published_body, revision = excluded.revision',
            [$key, $title, $body, $publishedTitle, $publishedBody, $savedRevision + 1]
        );
        if ($priorities !== null) {
            $json = json_encode($priorities, JSON_THROW_ON_ERROR);
            kv_set('portal_recruitment_draft', $json);
            if ($action === 'publish') {
                kv_set('portal_recruitment_published', $json);
            }
        }
        return match ($action) {
            'publish' => 'Bloc publié.',
            'unpublish' => 'Bloc retiré de l’accueil.',
            default => 'Brouillon enregistré.',
        };
    });
}
