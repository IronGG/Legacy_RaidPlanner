<?php
declare(strict_types=1);

const DISCORD_QUEUE_MAX_ATTEMPTS = 8;

/** Utilisable dans la transaction du producteur. La cible désigne un objet local, jamais un jeton. */
function discord_queue_enqueue(
    string $key,
    string $module,
    string $action,
    string $target,
    int $availableAt = 0,
    bool $coalesce = false,
    bool $replaySafe = false,
    bool $replaceRunning = true,
): void {
    $now = time();
    q(<<<'SQL'
        INSERT INTO discord_jobs(job_key,module,action,target,available_at,coalesce,replay_safe,updated_at,enqueued_at)
        VALUES(?,?,?,?,?,?,?,?,?)
        ON CONFLICT(job_key) DO UPDATE SET
            revision=discord_jobs.revision+1,
            available_at=CASE WHEN discord_jobs.state='done' THEN excluded.available_at
                ELSE MAX(discord_jobs.available_at,excluded.available_at) END,
            state=CASE WHEN discord_jobs.state='done' THEN 'pending' ELSE discord_jobs.state END,
            attempts=CASE WHEN discord_jobs.state='done' THEN 0 ELSE discord_jobs.attempts END,
            enqueued_at=CASE WHEN discord_jobs.state='done' THEN excluded.enqueued_at ELSE discord_jobs.enqueued_at END,
            last_result=CASE WHEN discord_jobs.state='done' THEN NULL ELSE discord_jobs.last_result END,
            updated_at=excluded.updated_at
        WHERE discord_jobs.coalesce=1 AND excluded.coalesce=1
          AND discord_jobs.module=excluded.module AND discord_jobs.action=excluded.action
          AND discord_jobs.target=excluded.target AND discord_jobs.replay_safe=excluded.replay_safe
          AND (discord_jobs.state IN ('pending','done') OR (discord_jobs.state='running' AND ?))
        SQL, [$key,$module,$action,$target,max($now,$availableAt),$coalesce,$replaySafe,$now,$now,$replaceRunning]);
}

/** Réserve un seul travail. Le réseau doit être utilisé après le retour de cette fonction. */
function discord_queue_claim(string $module, int $leaseSeconds = 120, ?string $action = null, ?string $key = null, bool $ignoreSchedule = false): ?array
{
    return tx(function () use ($module, $leaseSeconds, $action, $key, $ignoreSchedule): ?array {
        $now = time();
        q(<<<'SQL'
            UPDATE discord_jobs SET
                state=CASE WHEN replay_safe=0 THEN 'uncertain' WHEN attempts>=? THEN 'failed' ELSE 'pending' END,
                lease_token=NULL, lease_until=NULL, updated_at=?, last_result='Réservation expirée'
            WHERE module=? AND state='running' AND lease_until<=? AND (? IS NULL OR action=?) AND (? IS NULL OR job_key=?)
            SQL, [DISCORD_QUEUE_MAX_ATTEMPTS,$now,$module,$now,$action,$action,$key,$key]);

        $job = q(<<<'SQL'
            SELECT id,job_key,module,action,target,revision,attempts,replay_safe
            FROM discord_jobs WHERE module=? AND state='pending' AND (available_at<=? OR ?) AND (? IS NULL OR action=?) AND (? IS NULL OR job_key=?)
            ORDER BY available_at,id LIMIT 1
            SQL, [$module,$now,$ignoreSchedule && $key !== null,$action,$action,$key,$key])->fetch();
        if (!$job) return null;

        $job['lease_token'] = bin2hex(random_bytes(16));
        $job['attempts'] = (int) $job['attempts'] + 1;
        q(<<<'SQL'
            UPDATE discord_jobs SET state='running',attempts=?,lease_token=?,lease_until=?,updated_at=?
            WHERE id=?
            SQL, [$job['attempts'],$job['lease_token'],$now + max(1,$leaseSeconds),$now,$job['id']]);
        return $job;
    });
}

function discord_queue_owns(array $job): bool
{
    return (bool) q("SELECT 1 FROM discord_jobs WHERE id=? AND state='running' AND lease_token=? AND lease_until>?",
        [$job['id'],$job['lease_token'],time()])->fetchColumn();
}

/** Une révision arrivée pendant l'envoi reste à traiter après le succès de la précédente. */
function discord_queue_complete(array $job): bool
{
    return q(<<<'SQL'
        UPDATE discord_jobs SET
            state=CASE WHEN revision=? THEN 'done' ELSE 'pending' END,
            attempts=0, lease_token=NULL, lease_until=NULL, updated_at=?, last_result=NULL
        WHERE id=? AND state='running' AND lease_token=?
        SQL, [$job['revision'],time(),$job['id'],$job['lease_token']])->rowCount() === 1;
}

/** À utiliser quand le résultat est connu. Une création incertaine exige un rapprochement. */
function discord_queue_retry(array $job, int $availableAt, ?string $result = null): bool
{
    $state = $job['attempts'] >= DISCORD_QUEUE_MAX_ATTEMPTS ? 'failed' : 'pending';
    return q(<<<'SQL'
        UPDATE discord_jobs SET state=?,available_at=MAX(available_at,?),lease_token=NULL,lease_until=NULL,updated_at=?,last_result=?
        WHERE id=? AND state='running' AND lease_token=?
        SQL, [$state,$availableAt,time(),$result,$job['id'],$job['lease_token']])->rowCount() === 1;
}

function discord_queue_stop(array $job, bool $uncertain = false, ?string $result = null): bool
{
    return q(<<<'SQL'
        UPDATE discord_jobs SET state=?,lease_token=NULL,lease_until=NULL,updated_at=?,last_result=?
        WHERE id=? AND state='running' AND lease_token=?
        SQL, [$uncertain?'uncertain':'failed',time(),$result,$job['id'],$job['lease_token']])->rowCount() === 1;
}

/** Le travail a été réservé mais aucun appel n'a été tenté. */
function discord_queue_defer(array $job, int $availableAt, ?string $result = null): bool
{
    return q(<<<'SQL'
        UPDATE discord_jobs SET state='pending', attempts=MAX(0,attempts-1),
            available_at=MAX(available_at,?), lease_token=NULL, lease_until=NULL, updated_at=?,last_result=?
        WHERE id=? AND state='running' AND lease_token=?
        SQL, [$availableAt,time(),$result,$job['id'],$job['lease_token']])->rowCount() === 1;
}

/** Le gestionnaire retourne une échéance s'il doit être reporté sans appel. */
function discord_queue_drain_refreshes(string $module, int $limit, callable $refresh, ?DiscordCronModule $progress = null): void
{
    for ($i = 0; $i < $limit; $i++) {
        if ($progress && !$progress->canContinue()) return;
        $job = discord_queue_claim($module, action:'refresh');
        if (!$job) return;
        try {
            $deferUntil = $refresh($job);
        } catch (Throwable $e) {
            $next = discord_queue_record_delivery_error($job, $e, false);
            if ($e instanceof DiscordRateLimited && $next > 0) $progress?->recordDeferred();
            else $progress?->recordFailure();
            if (!($e instanceof DiscordError)) {
                error_log('Legacy file Discord · ' . $module . ' · ' . get_class($e));
            }
            continue;
        }
        if ($deferUntil !== null) {
            discord_queue_defer($job, $deferUntil);
            $progress?->recordDeferred();
        } else {
            discord_queue_complete($job);
        }
    }
}

function discord_queue_record_delivery_error(array $job, Throwable $e, bool $creatingMessage): int
{
    if ($e instanceof DiscordRateLimited) {
        if ($e->requestSent) discord_queue_retry($job, $e->retryAt, 'Discord HTTP 429');
        else discord_queue_defer($job, $e->retryAt, 'Limitation Discord en cours');
        return $e->requestSent && $job['attempts'] >= DISCORD_QUEUE_MAX_ATTEMPTS ? 0 : $e->retryAt;
    }
    $label = $e instanceof DiscordError ? discord_queue_error_label($e) : 'Erreur technique';
    $transient = $e instanceof DiscordTransportError || ($e instanceof DiscordError && $e->getCode() >= 500);
    if ($creatingMessage && (!($e instanceof DiscordError) || $transient || $e->getCode() < 400)) {
        discord_queue_stop($job, true, $label);
        return 0;
    }
    if ($transient) {
        $next = time() + min(900, 15 * (2 ** min(6, $job['attempts'] - 1)));
        discord_queue_retry($job, $next, $label);
        return $job['attempts'] >= DISCORD_QUEUE_MAX_ATTEMPTS ? 0 : $next;
    }
    discord_queue_stop($job, result:$label);
    return 0;
}

/** Relance explicite après correction d'un échec certain. */
function discord_queue_restart_failures(string $module, string $action, ?string $key = null): void
{
    q("UPDATE discord_jobs SET state='pending',available_at=?,attempts=0,updated_at=?,last_result=NULL
        WHERE module=? AND action=? AND state='failed' AND (? IS NULL OR job_key=?)", [time(),time(),$module,$action,$key,$key]);
}

/** Les opérations uniques conservent leur trace, utilisée pour la déduplication. */
function discord_queue_prune(int $before): int
{
    return q("DELETE FROM discord_jobs WHERE id IN (SELECT id FROM discord_jobs WHERE state='done'
        AND coalesce=1 AND updated_at<? LIMIT 200)", [$before])->rowCount();
}

function discord_queue_error_label(DiscordError $e): string
{
    if ($e instanceof DiscordTransportError) return 'Transport Discord';
    $code = $e->getCode();
    return $code >= 400 && $code < 600 ? 'Discord HTTP '.$code : 'Erreur Discord';
}

function discord_queue_retry_failed_job(int $id): bool
{
    return q("UPDATE discord_jobs SET state='pending',available_at=?,attempts=0,updated_at=?,last_result=NULL
        WHERE id=? AND state='failed'", [time(),time(),$id])->rowCount() === 1;
}

function discord_queue_summary(): array
{
    $counts = q('SELECT state, COUNT(*) FROM discord_jobs GROUP BY state')->fetchAll(PDO::FETCH_KEY_PAIR);
    $waiting = q("SELECT MIN(enqueued_at) AS oldest, MIN(available_at) AS next FROM discord_jobs WHERE state='pending'")->fetch();
    $attention = q("SELECT id,module,action,state,attempts,updated_at,last_result
        FROM discord_jobs WHERE state IN ('uncertain','failed')
        ORDER BY updated_at DESC,id DESC LIMIT 10")->fetchAll();
    return ['counts'=>$counts, 'waiting'=>$waiting, 'attention'=>$attention];
}
