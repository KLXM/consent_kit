<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKit\ConsentKitAddon;
use Klxm\ConsentKit\Schema as Tables;
use Klxm\ConsentKitBase\Port\Store;
use Klxm\ConsentKitBase\Schema;
use Override;
use Redaxo\Core\Database\Sql;
use Throwable;

/** Store of the shared core on rex_sql (tables in {@see Tables}, settings and small values in the addon config) */
final class RexStore implements Store
{
    /** @var list<array<string, mixed>>|null */
    private ?array $cache = null;

    #[Override]
    public function ready(): bool
    {
        try {
            return [] !== Sql::factory()->getArray('SHOW TABLES LIKE ?', [Tables::LOG]);
        } catch (Throwable) {
            return false;
        }
    }

    #[Override]
    public function services(bool $onlyActive = false): array
    {
        if (null === $this->cache) {
            try {
                $rows = Sql::factory()->getArray('SELECT * FROM ' . Tables::SERVICE . ' ORDER BY prio, id');
            } catch (Throwable) {
                $rows = [];
            }
            $this->cache = Schema::sortServices(array_map(Schema::decodeService(...), $rows));
        }

        return $onlyActive ? array_values(array_filter($this->cache, static fn (array $s): bool => $s['active'])) : $this->cache;
    }

    #[Override]
    public function service(int $id): ?array
    {
        return array_find($this->services(), static fn (array $s): bool => $s['id'] === $id);
    }

    #[Override]
    public function serviceByKey(string $key): ?array
    {
        return array_find($this->services(), static fn (array $s): bool => $s['skey'] === $key);
    }

    #[Override]
    public function saveService(int $id, array $data): int
    {
        $row = Schema::encodeService($data);
        $row['updatedate'] = date('Y-m-d H:i:s');
        $sql = Sql::factory()->setTable(Tables::SERVICE);
        if ($id > 0) {
            $sql->setValues($row)->setWhere(['id' => $id])->update();
        } else {
            $row['createdate'] = $row['updatedate'];
            $row['prio'] ??= 1 + (int) (Sql::factory()->getArray('SELECT MAX(prio) AS m FROM ' . Tables::SERVICE)[0]['m'] ?? 0);
            foreach (Schema::JSON_COLUMNS as $k) {
                $row[$k] ??= '[]';
            }
            $sql->setValues($row)->insert();
            $id = $sql->getLastId();
        }
        $this->changed();

        return $id;
    }

    #[Override]
    public function deleteService(int $id): void
    {
        Sql::factory()->setTable(Tables::SERVICE)->setWhere(['id' => $id])->delete();
        $this->changed();
    }

    #[Override]
    public function settings(): array
    {
        return (array) ConsentKitAddon::instance()->getConfig('settings', []);
    }

    #[Override]
    public function saveSettings(array $settings): void
    {
        ConsentKitAddon::instance()->setConfig('settings', array_intersect_key($settings, Schema::SETTING_DEFAULTS));
        $this->changed();
    }

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return ConsentKitAddon::instance()->getConfig('kv_' . $key, $default);
    }

    #[Override]
    public function set(string $key, mixed $value): void
    {
        ConsentKitAddon::instance()->setConfig('kv_' . $key, $value);
        $this->changed();
    }

    #[Override]
    public function revision(string $domain, string $hash, array $snapshot): int
    {
        if (!$this->ready()) {
            return 0;
        }
        $latest = Sql::factory()->getArray('SELECT id, hash FROM ' . Tables::REVISION . ' WHERE host = ? ORDER BY id DESC LIMIT 1', [$domain])[0] ?? null;
        if (null !== $latest && $latest['hash'] === $hash) {
            return (int) $latest['id'];
        }
        $sql = Sql::factory()->setTable(Tables::REVISION)->setValues(['host' => $domain, 'hash' => $hash, 'createdate' => date('Y-m-d H:i:s'),
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $sql->insert();

        return $sql->getLastId();
    }

    #[Override]
    public function findRevision(int $id): ?array
    {
        $r = Sql::factory()->getArray('SELECT * FROM ' . Tables::REVISION . ' WHERE id = ?', [$id])[0] ?? null;
        if (null === $r) {
            return null;
        }
        $r['snapshot'] = json_decode((string) $r['snapshot'], true) ?: [];
        $r['created_at'] = $r['createdate'];

        return $r;
    }

    #[Override]
    public function logAdd(array $row): void
    {
        Sql::factory()->setTable(Tables::LOG)->setValues([
            'consent_id' => (string) $row['consent_id'], 'createdate' => (string) $row['created_at'], 'host' => (string) $row['host'],
            'revision_id' => (int) $row['revision_id'], 'action' => (string) $row['action'],
            'accepted' => json_encode(array_values((array) $row['accepted'])), 'rejected' => json_encode(array_values((array) $row['rejected'])),
            'gpc' => $row['gpc'] ? 1 : 0, 'lang' => (string) $row['lang'],
        ])->insert();
    }

    #[Override]
    public function logFind(array $filter, int $limit, int $offset = 0): array
    {
        [$w, $p] = $this->where($filter);
        $rows = Sql::factory()->getArray('SELECT * FROM ' . Tables::LOG . " WHERE $w ORDER BY id DESC LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $p);

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'created_at' => (string) $r['createdate'], 'gpc' => (bool) $r['gpc'],
            'accepted' => json_decode((string) $r['accepted'], true) ?: [], 'rejected' => json_decode((string) $r['rejected'], true) ?: []] + $r, $rows);
    }

    #[Override]
    public function logCount(array $filter = []): int
    {
        [$w, $p] = $this->where($filter);

        return (int) (Sql::factory()->getArray('SELECT COUNT(*) AS n FROM ' . Tables::LOG . " WHERE $w", $p)[0]['n'] ?? 0);
    }

    #[Override]
    public function logLatest(int $since): array
    {
        $rows = Sql::factory()->getArray('SELECT l.action, l.accepted FROM ' . Tables::LOG . ' l
            JOIN (SELECT consent_id, MAX(id) AS mid FROM ' . Tables::LOG . ' WHERE createdate >= ? GROUP BY consent_id) x ON x.mid = l.id', [date('Y-m-d H:i:s', $since)]);

        return array_map(static fn (array $r): array => ['action' => (string) $r['action'], 'accepted' => json_decode((string) $r['accepted'], true) ?: []], $rows);
    }

    #[Override]
    public function logPurge(int $before): int
    {
        $cut = date('Y-m-d H:i:s', $before);
        $n = (int) (Sql::factory()->getArray('SELECT COUNT(*) AS n FROM ' . Tables::LOG . ' WHERE createdate < ?', [$cut])[0]['n'] ?? 0);
        if ($n > 0) {
            Sql::factory()->setQuery('DELETE FROM ' . Tables::LOG . ' WHERE createdate < ?', [$cut]);
        }

        return $n;
    }

    /** After every change: caches of the core and the page cache (the configuration is part of the HTML) */
    private function changed(): void
    {
        $this->cache = null;
        \Klxm\ConsentKitBase\Consent::flush();
    }

    /** @return array{0: string, 1: list<string>} */
    private function where(array $f): array
    {
        $w = ['1=1'];
        $p = [];
        foreach (['id' => 'consent_id = ?', 'action' => 'action = ?', 'domain' => 'host = ?'] as $k => $cond) {
            if (isset($f[$k])) {
                $w[] = $cond;
                $p[] = (string) $f[$k];
            }
        }
        if (isset($f['from'])) {
            $w[] = 'createdate >= ?';
            $p[] = $f['from'] . ' 00:00:00';
        }
        if (isset($f['to'])) {
            $w[] = 'createdate <= ?';
            $p[] = $f['to'] . ' 23:59:59';
        }

        return [implode(' AND ', $w), $p];
    }
}
