<?php

namespace Klxm\ConsentKit\Console;

use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Presets;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'consent:add', description: 'Adds a service from a preset (e.g. youtube, matomo) – with --param key=value and --active')]
final class AddCommand extends AbstractCommand
{
    /** @param list<string> $param */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Key of the preset (consent:add --list shows all)')] string $preset = '',
        #[Option(description: 'Value of a placeholder, e.g. --param site_id=3 (repeatable)')] array $param = [],
        #[Option(description: 'Activate the service right away')] bool $active = false,
        #[Option(description: 'List the presets')] bool $list = false,
    ): int {
        if ($list || '' === $preset) {
            foreach (Presets::all() as $k => $p) {
                $io->writeln(sprintf('%-24s %-11s %s', $k, $p['group'] ?? '', $p['name'] ?? ''));
            }

            return self::SUCCESS;
        }
        $s = Presets::toService($preset);
        if (null === $s) {
            $io->error('Unknown preset "' . $preset . '".');

            return self::FAILURE;
        }
        foreach ($param as $kv) {
            [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
            $s['params'][trim($k)] = trim($v);
        }
        $s['active'] = $active;
        $existing = Ports::store()->serviceByKey($preset);
        $id = Ports::store()->saveService((int) ($existing['id'] ?? 0), $s);
        $complete = Compiler::isComplete(Ports::store()->service($id) ?? $s);
        $io->success(sprintf('%s „%s“ (id %d)%s%s.', null !== $existing ? 'Updated' : 'Added', $s['name'], $id, $active ? ', active' : ', inactive',
            $complete ? '' : ' – incomplete: placeholders missing (' . implode(', ', array_column($s['param_defs'], 'key')) . ')'));

        return self::SUCCESS;
    }
}
