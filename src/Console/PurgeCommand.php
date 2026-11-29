<?php

namespace Klxm\ConsentKit\Console;

use Klxm\ConsentKitBase\Log;
use Redaxo\Core\Console\AbstractCommand;
use Redaxo\Core\Cronjob\AsCronjob;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'consent:purge', description: 'Deletes log entries older than the retention period (setting, default 1095 days)')]
final class PurgeCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io, #[Option(description: 'Days to keep (overrides the setting, 0 = keep all)')] ?int $days = null): int
    {
        $io->success(self::purgeLog($days));

        return self::SUCCESS;
    }

    /** Daily at 03:50 like KLXM Studio */
    #[AsCronjob('consent_kit_purge', '50 3 * * *')]
    public static function cron(): string
    {
        return self::purgeLog(null);
    }

    private static function purgeLog(?int $days): string
    {
        return sprintf('%d log entries deleted.', Log::purge($days));
    }
}
