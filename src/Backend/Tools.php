<?php

namespace Klxm\ConsentKit\Backend;

use Klxm\ConsentKit\ConsentKitAddon;
use Klxm\ConsentKit\RateLimit;
use Klxm\ConsentKitBase\Catalog;
use Klxm\ConsentKitBase\Scanner;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Language\Language;
use RuntimeException;
use Throwable;

use function Redaxo\Core\View\escape;

/**
 * Helpers of the page „Werkzeuge“: Open Cookie Database download, consent_manager tables, signed hidden fields and
 * the names found by the cookie scanner.
 */
final class Tools
{
    public const string CATALOG_FILE = 'open-cookie-database.csv';
    public const array CM_TABLES = ['cookiegroups' => 'consent_manager_cookiegroup', 'cookies' => 'consent_manager_cookie', 'domains' => 'consent_manager_domain'];

    /** Copy of the Open Cookie Database in the data folder of the addon */
    public static function catalogFile(): string
    {
        return ConsentKitAddon::instance()->getDataPath(self::CATALOG_FILE);
    }

    /** Download the current CSV of the OCD and store it (only on request, never automatically) */
    public static function updateCatalog(): int
    {
        return Catalog::store(self::fetch(Catalog::SOURCE), self::catalogFile(), ['source' => Catalog::SOURCE]);
    }

    /** GET with the HTTP client of the core (fallback: stream with timeout) */
    public static function fetch(string $url): string
    {
        if (method_exists(Core::class, 'getHttpClient')) {
            $res = Core::getHttpClient()->request('GET', $url, ['timeout' => 20, 'max_duration' => 60]);
            if (200 !== $res->getStatusCode()) {
                throw new RuntimeException('HTTP ' . $res->getStatusCode() . ' – ' . $url);
            }

            return $res->getContent();
        }
        $ctx = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'REDAXO', 'follow_location' => 1]]);
        $body = @file_get_contents($url, false, $ctx);
        if (false === $body) {
            throw new RuntimeException('Download failed – ' . $url);
        }

        return $body;
    }

    /** All three tables of consent_manager exist */
    public static function hasConsentManager(): bool
    {
        try {
            $tables = Sql::factory()->getTablesAndViews(Core::TABLE_PREFIX . 'consent_manager_');
        } catch (Throwable) {
            return false;
        }
        foreach (self::CM_TABLES as $t) {
            if (!in_array(Core::TABLE_PREFIX . $t, $tables, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{cookiegroups: list<array>, cookies: list<array>, domains: list<array>} rows of the consent_manager tables */
    public static function consentManagerRows(): array
    {
        $out = ['cookiegroups' => [], 'cookies' => [], 'domains' => []];
        foreach (self::CM_TABLES as $k => $t) {
            $out[$k] = Sql::factory()->getArray('SELECT * FROM ' . Sql::factory()->escapeIdentifier(Core::TABLE_PREFIX . $t));
        }

        return $out;
    }

    /** @return array<int, string> clang_id => language code (start language first) */
    public static function clangCodes(): array
    {
        $out = [];
        foreach (Language::getAll() as $l) {
            $out[$l->id] = strtolower($l->code);
        }
        $start = Language::getStartId();
        if (isset($out[$start])) {
            $out = [$start => $out[$start]] + $out;
        }

        return $out;
    }

    /** Hidden field with a signed value (base64 + HMAC), see verify() */
    public static function signedField(string $name, string $value): string
    {
        $v = base64_encode($value);

        return '<input type="hidden" name="' . escape($name) . '" value="' . escape($v) . '">'
            . '<input type="hidden" name="' . escape($name) . '_sig" value="' . escape(self::sig($v)) . '">';
    }

    /** Value of a signed field or null when the signature does not fit */
    public static function verify(string $b64, string $sig): ?string
    {
        if ('' === $b64 || !hash_equals(self::sig($b64), $sig)) {
            return null;
        }
        $v = base64_decode($b64, true);

        return false === $v ? null : $v;
    }

    /**
     * Names found by the scanner (JSON of the browser) → entries and hosts as Http::scan() takes them
     *
     * @return array{page: string, entries: list<array>, hosts: list<array>}
     */
    public static function found(string $json): array
    {
        $d = strlen($json) <= 512 * 1024 ? json_decode($json, true) : null;
        $d = is_array($d) ? $d : [];
        $entries = $hosts = [];
        foreach (array_slice(is_array($d['entries'] ?? null) ? array_values($d['entries']) : [], 0, Scanner::MAX_ENTRIES) as $e) {
            if (is_array($e) && is_string($e['name'] ?? null)) {
                $entries[] = ['name' => substr($e['name'], 0, 191), 'type' => (string) ($e['type'] ?? 'cookie'), 'days' => is_numeric($e['days'] ?? null) ? (float) $e['days'] : null];
            }
        }
        foreach (array_slice(is_array($d['hosts'] ?? null) ? array_values($d['hosts']) : [], 0, Scanner::MAX_HOSTS) as $h) {
            if (is_array($h) && is_string($h['host'] ?? null)) {
                $hosts[] = ['host' => substr($h['host'], 0, 253), 'kind' => (string) ($h['kind'] ?? 'script')];
            }
        }

        return ['page' => is_string($d['page'] ?? null) ? substr($d['page'], 0, 500) : '', 'entries' => $entries, 'hosts' => $hosts];
    }

    private static function sig(string $v): string
    {
        return hash_hmac('sha256', 'consent_kit_tools|' . $v, RateLimit::secret());
    }
}
