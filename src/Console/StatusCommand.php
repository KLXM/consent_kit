<?php

namespace Klxm\ConsentKit\Console;

use Klxm\ConsentKitBase\Consent;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'consent:status', description: 'Shows per domain the active services, whether the banner appears and the CSP hosts after consent')]
final class StatusCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io): int
    {
        foreach (Consent::statusLines() as $line) {
            $io->writeln($line);
        }

        return self::SUCCESS;
    }
}
