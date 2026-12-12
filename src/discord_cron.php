<?php
declare(strict_types=1);

final class DiscordCronModule
{
    private bool $failed = false;
    private bool $deferred = false;
    private bool $disabled = false;

    public function __construct(private readonly int $deadline)
    {
    }

    public function canContinue(): bool
    {
        if (hrtime(true) < $this->deadline) return true;
        $this->deferred = true;
        return false;
    }

    public function recordDeferred(): void { $this->deferred = true; }
    public function recordFailure(): void { $this->failed = true; }
    public function recordDisabled(): void { $this->disabled = true; }
    public function failed(): bool { return $this->failed; }
    public function deferred(): bool { return $this->deferred; }

    public function outcome(): string
    {
        if ($this->failed && $this->deferred) return 'Échec et travail reporté';
        if ($this->failed) return 'Échec (voir journal)';
        if ($this->deferred) return 'Travail reporté';
        if ($this->disabled) return 'Désactivé';
        return 'Terminé';
    }
}

/** Le budget est vérifié entre les éléments. Un appel déjà engagé garde son délai habituel. */
function discord_cron_run_modules(array $modules, int $budgetSeconds = 48): array
{
    $start = hrtime(true);
    $deadline = $start + $budgetSeconds * 1_000_000_000;
    $runId = bot_diag_cron_start('cron', 'Planificateur');
    $log = [];
    $failed = false;
    $deferred = false;
    $remainingModules = count($modules);

    foreach ($modules as $name => $run) {
        $moduleStart = hrtime(true);
        $moduleDeadline = $moduleStart + intdiv(max(0, $deadline - $moduleStart), $remainingModules--);
        $progress = new DiscordCronModule($moduleDeadline);
        $moduleId = bot_diag_cron_start('cron_module', $name);
        try {
            if ($progress->canContinue()) {
                foreach ($run($progress) as $line) $log[] = $line;
            }
        } catch (Throwable $e) {
            $progress->recordFailure();
            error_log('Legacy CRON Discord · ' . $name . ' · ' . get_class($e));
            $log[] = $name . ' : échec du traitement.';
        } finally {
            bot_diag_cron_finish($moduleId, $moduleStart, $progress->outcome());
        }
        if ($progress->deferred()) $log[] = $name . ' : travail reporté.';
        $failed = $failed || $progress->failed();
        $deferred = $deferred || $progress->deferred();
    }

    $outcome = match (true) {
        $failed && $deferred => 'Terminé avec erreurs et reports',
        $failed => 'Terminé avec erreurs',
        $deferred => 'Terminé avec reports',
        default => 'Terminé (voir journal)',
    };
    bot_diag_cron_finish($runId, $start, $outcome);
    return $log ?: ['Rien à faire.'];
}
