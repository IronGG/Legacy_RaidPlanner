<?php
declare(strict_types=1);

final class PortalNewsRateLimit extends RuntimeException
{
    public function __construct(public readonly int $retryAt)
    {
        parent::__construct('HTTP 429 : import différé.');
    }
}

function portal_news_sources(): array
{
    $board = 'https://api-global-community.plaync.com/aion2_global/board/';
    $query = '/article/search/moreArticle?isVote=true&moreSize=12&moreDirection=BEFORE&previousArticleId=0';
    $site = 'https://aion2.plaync.com/fr-fr';
    return [
        'notice' => ['Annonces', $site . '/board/notice/list?redirect=false', $board . 'notice_fr' . $query],
        'update' => ['Mises à jour', $site . '/board/update/list', $board . 'update_fr' . $query],
        'events' => ['Événements', $site . '/eventon',
            'https://promotion.plaync.com/fr-fr/eventon/item?' . http_build_query([
                'tag' => 'MKT_PROMOTION,DOMAIN_AION2_GLOBAL,COUNTRY_FR,',
                'status' => 'RUNNING',
                'pageSize' => 12,
                'page' => 1,
            ])],
    ];
}

function portal_news_download(string $url): array
{
    $context = stream_context_create(['http' => [
        'timeout' => aion_settings()['news_timeout'],
        'follow_location' => 0,
        'ignore_errors' => true,
        'header' => "Accept: application/json\r\nAccept-Language: fr-FR\r\nUser-Agent: LegacyRaidPlanner/1.0\r\n",
    ]]);
    $body = @file_get_contents($url, false, $context, 0, 512001);
    $status = $http_response_header[0] ?? 'Aucune réponse HTTP';
    if (preg_match('~^HTTP/\S+ 429(?: |$)~', $status)) {
        throw new PortalNewsRateLimit(aion_retry_at($http_response_header, time()));
    }
    if ($body === false || !preg_match('~^HTTP/\S+ 200(?: |$)~', $status) || strlen($body) > 512000) {
        throw new RuntimeException($status);
    }
    $payload = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
        throw new UnexpectedValueException('Réponse JSON invalide.');
    }
    return $payload;
}

function portal_news_entries(string $kind, array $payload, ?int $limit = 3): array
{
    $isEvent = $kind === 'events';
    $items = $payload[$isEvent ? 'content' : 'contentList'] ?? null;
    if (!is_array($items) || !array_is_list($items)) {
        throw new UnexpectedValueException('Format de liste NC inconnu.');
    }

    $entries = [];
    foreach ($items as $item) {
        $title = $item[$isEvent ? 'itemTitle' : 'title'] ?? null;
        $date = $isEvent ? ($item['itemStart'] ?? null) : ($item['timestamps']['postedAt'] ?? null);
        $timestamp = is_string($date) ? strtotime($date) : false;
        if (!is_string($title) || trim($title) === '' || $timestamp === false) {
            continue;
        }
        if ($isEvent) {
            $links = array_column($item['marketingEntrySet'] ?? [], 'entryUrl', 'entryDevice');
            $url = $links['NORMAL'] ?? reset($links);
            if (is_string($url) && str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                $url = 'https://aion2.plaync.com' . $url;
            }
            if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || !in_array(parse_url($url, PHP_URL_HOST), ['aion2.plaync.com', 'promotion.plaync.com', 'lounge.plaync.com'], true)) {
                $url = 'https://aion2.plaync.com/fr-fr/eventon';
            }
            $key = $item['idx'] ?? $title;
        } else {
            $key = $item['id'] ?? null;
            if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $key)) {
                continue;
            }
            $url = 'https://aion2.plaync.com/fr-fr/board/' . $kind . '/view?articleId=' . rawurlencode($key);
        }
        $entries[$key] = ['id' => (string) $key, 'title' => mb_substr(trim($title), 0, 240), 'date' => $timestamp, 'url' => $url];
    }
    if (!$entries && ($items || !$isEvent)) {
        throw new UnexpectedValueException('Aucune entrée NC exploitable.');
    }
    usort($entries, static fn(array $a, array $b): int => $b['date'] <=> $a['date']);
    return $limit === null ? $entries : array_slice($entries, 0, $limit);
}
