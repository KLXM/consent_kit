<?php

namespace Klxm\ConsentKit\Console;

use Klxm\ConsentKitBase\SelfTest;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'consent:selftest', description: 'Checks presets, compiled services, banner decision and placeholder markup of the consent core (no database changes)')]
final class SelftestCommand extends AbstractCommand
{
    public function __invoke(): int
    {
        return SelfTest::run();
    }
}
