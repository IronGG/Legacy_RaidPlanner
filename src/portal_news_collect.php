<?php
declare(strict_types=1);

require_once __DIR__ . '/portal_official_news.php';

const PORTAL_NEWS_COLLECTION_INTERVAL = 3600;

function portal_news_due(): array
{
    if (!site_feature_enabled('portal') && !bot_portal_automation_enabled('aion_news')) {
        return [];
    }
    $now = time();
    $due = [];
    foreach (portal_news_sources() as $key => $source) {
        $diagnostic = json_decode(kv_get('portal_news_diagnostic_' . $key, '{}'), true);
        $host = parse_url($source[2], PHP_URL_HOST);
        if (kv_get('portal_news_enabled_' . $key, '1') === '1'
            && (int) kv_get('portal_news_retry_' . $host, '0') <= $now
            && (int) ($diagnostic['time'] ?? 0) <= $now - PORTAL_NEWS_COLLECTION_INTERVAL) {
            $due[$key] = $source;
        }
    }
    return $due;
}

function portal_news_collect(?DiscordCronModule $progress = null): array
{
    $lines = [];
    $failed = false;
    if (!portal_news_due()) return ['lines' => ['Aucun flux AION 2 à actualiser.'], 'failed' => false];

    $lock = @fopen(dirname(cfg('db_path')) . '/portal-news.lock', 'c');
    if (!$lock) throw new RuntimeException('Verrou de collecte AION 2 indisponible.');
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        $progress?->recordDeferred();
        return ['lines' => ['Collecte AION 2 déjà en cours.'], 'failed' => false];
    }
    try {
        foreach (portal_news_due() as $key => [, , $url]) {
            if ($progress && !$progress->canContinue()) break;
            $cooldownKey = 'portal_news_retry_' . parse_url($url, PHP_URL_HOST);
            if ((int) kv_get($cooldownKey, '0') > time()) continue;
            $started = hrtime(true);
            try {
                $entries = portal_news_entries($key, portal_news_download($url), null);
                tx(function () use ($key, $entries, $started): void {
                    kv_set('portal_official_news_' . $key, json_encode(array_slice($entries, 0, 3), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                    bot_portal_collect_aion($key, $entries);
                    kv_set('portal_news_diagnostic_' . $key, json_encode([
                        'time' => time(), 'ok' => true, 'ms' => (int) ((hrtime(true) - $started) / 1000000),
                    ], JSON_THROW_ON_ERROR));
                });
                $lines[] = $key . ' : ' . count($entries) . ' entrée(s) enregistrée(s).';
            } catch (Throwable $e) {
                $failed = true;
                $progress?->recordFailure();
                $lines[] = $key . ' : collecte indisponible (voir diagnostic API AION 2).';
                try {
                    if ($e instanceof PortalNewsRateLimit) {
                        kv_set($cooldownKey, (string) $e->retryAt);
                    }
                    kv_set('portal_news_diagnostic_' . $key, json_encode([
                        'time' => time(), 'ok' => false, 'ms' => (int) ((hrtime(true) - $started) / 1000000),
                        'message' => mb_substr($e->getMessage(), 0, 250),
                    ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
                } catch (Throwable) {
                    $lines[] = 'Impossible d’enregistrer le diagnostic du flux.';
                }
            }
        }
        return ['lines' => $lines ?: ['Collecte AION 2 différée.'], 'failed' => $failed];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
