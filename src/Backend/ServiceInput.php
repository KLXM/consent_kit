<?php

namespace Klxm\ConsentKit\Backend;

use Klxm\ConsentKitBase\CodeGuard;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Events;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Presets;
use Klxm\ConsentKitBase\Schema;

/**
 * Form data of the service editor → data for Store::saveService() plus errors (field => message). Kept apart from
 * the page so it can be tested against the shared core without a backend.
 */
final class ServiceInput
{
    public const CSP = ['script' => 'script-src', 'connect' => 'connect-src', 'img' => 'img-src', 'frame' => 'frame-src'];

    /** Empty own service (no preset) */
    public static function blank(): array
    {
        return Schema::decodeService(['skey' => '', 'grp' => 'statistics', 'active' => false]);
    }

    /**
     * @param array<string, mixed> $in posted values (s[…])
     * @param array<string, mixed>|null $old stored service (decoded) or null for a new one
     * @return array{0: array<string, mixed>, 1: array<string, string>} data, errors
     */
    public static function parse(array $in, ?array $old): array
    {
        $errors = [];
        $code = CodeGuard::allowed();
        if (!$code) {
            unset($in['param_defs']);   // placeholder definitions of the stored service apply
        }
        $id = (int) ($old['id'] ?? 0);

        $key = strtolower(trim((string) ($in['skey'] ?? '')));
        if (null !== $old && empty($in['change_key'])) {
            $key = (string) $old['skey'];
        }
        if (!preg_match('~^[a-z0-9_]{1,60}$~', $key)) {
            $errors['skey'] = Ui::raw('consent_kit_err_key');
        } elseif (null !== ($other = Ports::store()->serviceByKey($key)) && (int) $other['id'] !== $id) {
            $errors['skey'] = Ui::raw('consent_kit_err_key_exists');
        } elseif (isset(Config::codeServices()[$key])) {
            $errors['skey'] = Ui::raw('consent_kit_err_key_code');
        }

        $name = trim((string) ($in['name'] ?? ''));
        if ('' === $name) {
            $errors['name'] = Ui::raw('consent_kit_err_name');
        }
        $grp = isset(Schema::GROUPS[$in['grp'] ?? '']) ? (string) $in['grp'] : 'statistics';
        $privacy = trim((string) ($in['privacy_url'] ?? ''));
        if ('' !== $privacy && !preg_match('~^https://[^\s]+$~i', $privacy)) {
            $errors['privacy_url'] = Ui::raw('consent_kit_err_https');
        }

        // placeholder definitions: from the stored service, editable as JSON (own services)
        $defs = array_values((array) ($old['param_defs'] ?? []));
        if (array_key_exists('param_defs', $in)) {
            $raw = trim((string) $in['param_defs']);
            $decoded = '' === $raw ? [] : json_decode($raw, true);
            if (!is_array($decoded) || !array_is_list($decoded)) {
                $errors['param_defs'] = Ui::raw('consent_kit_err_json_list');
            } else {
                $defs = [];
                foreach ($decoded as $d) {
                    if (!is_array($d) || !preg_match('~^[a-z0-9_]+$~', (string) ($d['key'] ?? ''))) {
                        $errors['param_defs'] = Ui::raw('consent_kit_err_param_defs');
                        break;
                    }
                    $defs[] = ['key' => (string) $d['key'], 'label' => is_array($d['label'] ?? null) ? $d['label'] : ['de' => (string) ($d['label'] ?? $d['key'])],
                        'placeholder' => (string) ($d['placeholder'] ?? ''), 'pattern' => (string) ($d['pattern'] ?? '')];
                }
            }
        }
        $params = [];
        foreach ($defs as $def) {
            $k = (string) ($def['key'] ?? '');
            $v = trim((string) ($in['params'][$k] ?? ''));
            if ('' !== $v && '' !== (string) ($def['pattern'] ?? '') && 0 === @preg_match('~' . str_replace('~', '\~', (string) $def['pattern']) . '~', $v)) {
                $errors['param_' . $k] = Ui::raw('consent_kit_err_param', Compiler::pick((array) ($def['label'] ?? []), Ports::texts()->adminLanguage()) ?: $k, (string) ($def['placeholder'] ?? ''));
            }
            if ('' !== $v) {
                $params[$k] = $v;
            }
        }
        foreach (CodeGuard::unsafeParams($params, $code) as $k) {
            $errors['param_' . $k] = Ui::raw('consent_kit_err_param_chars', $k);
        }

        // storage items: rows of the table, rows marked for removal and rows without a name are dropped
        $rows = [];
        foreach ((array) ($in['items'] ?? []) as $row) {
            if (is_array($row) && empty($row['remove'])) {
                $rows[] = $row;
            }
        }
        $items = Presets::items($rows);

        $csp = [];
        foreach (array_keys(self::CSP) as $k) {
            $csp[$k] = [];
            foreach (Ui::lines((string) ($in['csp'][$k] ?? '')) as $h) {
                $h = (string) preg_replace('~^(?!https?://)~', 'https://', rtrim($h, '/'));
                if (preg_match('~^https://(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+(:\d+)?$~i', $h)) {
                    $csp[$k][] = strtolower($h);
                } else {
                    $errors['csp_' . $k] = Ui::raw('consent_kit_err_csp', $h);
                }
            }
            $csp[$k] = array_values(array_unique($csp[$k]));
        }
        $embedHosts = array_values(array_unique(array_map(static fn (string $h): string => strtolower((string) preg_replace(['~^https?://~i', '~/.*$~'], '', $h)),
            Ui::lines((string) ($in['embed_hosts'] ?? '')))));

        $domains = array_keys(Compiler::domains());
        $hosts = array_values(array_intersect($domains, array_map('strval', (array) ($in['hosts'] ?? []))));
        if (count($domains) <= 1 || count($hosts) === count($domains) || [] === $hosts) {
            $hosts = [];   // all domains (the switch "active" turns a service off everywhere)
        }

        [$events, $e] = self::jsonList((string) ($in['events'] ?? ''), 'events');
        $errors += $e;
        [$variants, $e] = self::jsonList((string) ($in['variants'] ?? ''), 'variants');
        $errors += $e;

        $data = [
            'skey' => $key, 'grp' => $grp, 'name' => mb_substr($name, 0, 190), 'provider' => trim((string) ($in['provider'] ?? '')), 'privacy_url' => $privacy,
            'third_country' => mb_substr(trim((string) ($in['third_country'] ?? '')), 0, 190),
            'description' => array_filter(['de' => trim((string) ($in['description_de'] ?? '')), 'en' => trim((string) ($in['description_en'] ?? ''))], static fn (string $x): bool => '' !== $x)
                + array_diff_key((array) ($old['description'] ?? []), ['de' => 1, 'en' => 1]),
            'params' => $params, 'param_defs' => $defs,
            'gcm' => array_values(array_intersect(Schema::GCM_SIGNALS, array_map('strval', (array) ($in['gcm'] ?? [])))),
            'embed_hosts' => $embedHosts, 'csp' => $csp, 'items' => $items, 'events' => Events::normalize($events), 'variants' => self::variants($variants),
            'hosts' => $hosts, 'active' => !empty($in['active']), 'embed_only' => !empty($in['embed_only']),
        ];
        foreach (Schema::CODE_FIELDS as $f) {
            $data[$f] = str_replace("\r\n", "\n", (string) ($in[$f] ?? ''));
        }
        if (null === $old) {
            $data += ['preset' => '', 'sources' => [], 'verified' => '', 'note' => []];
        }
        // without the code permission the stored code stays, whatever was sent
        $data = CodeGuard::lock($data, $old, $code);
        if (!$code) {
            unset($errors['csp_script'], $errors['csp_connect'], $errors['csp_img'], $errors['csp_frame'], $errors['events'], $errors['variants']);
        }

        if ($data['active'] && [] === $errors && !Compiler::isComplete(self::probe($data, $old))) {
            $errors['params'] = Ui::raw('consent_kit_err_incomplete');
        }

        return [$data, $errors];
    }

    /** Data merged onto the stored service, decoded like a row of the store (for isComplete and re-rendering the form) */
    public static function probe(array $data, ?array $old): array
    {
        return array_replace($old ?? self::blank(), $data);
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} */
    private static function jsonList(string $raw, string $field): array
    {
        $raw = trim($raw);
        if ('' === $raw) {
            return [[], []];
        }
        $d = json_decode($raw, true);
        if (!is_array($d) || !array_is_list($d) || [] !== array_filter($d, static fn (mixed $x): bool => !is_array($x))) {
            return [[], [$field => Ui::raw('consent_kit_err_json_list')]];
        }

        return [$d, []];
    }

    /** Variants: domain and/or language, own values for placeholders and code fields */
    private static function variants(array $raw): array
    {
        $out = [];
        foreach ($raw as $v) {
            $row = ['domain' => (string) ($v['domain'] ?? ''), 'lang' => strtolower((string) ($v['lang'] ?? '')),
                'params' => array_map('strval', array_filter((array) ($v['params'] ?? []), 'is_scalar'))];
            foreach (Schema::CODE_FIELDS as $f) {
                if (isset($v[$f]) && '' !== trim((string) $v[$f])) {
                    $row[$f] = str_replace("\r\n", "\n", (string) $v[$f]);
                }
            }
            if ('' !== $row['domain'] || '' !== $row['lang']) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** Pretty JSON for the text fields (events, variants, placeholder definitions) */
    public static function json(array $v): string
    {
        return [] === $v ? '' : (string) json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** New service from a preset (inactive); a second instance gets a numbered key */
    public static function fromPreset(string $presetKey): ?int
    {
        $data = Presets::toService($presetKey);
        if (null === $data) {
            return null;
        }
        $store = Ports::store();
        $base = (string) $data['skey'];
        if (null !== $store->serviceByKey($base) || isset(Config::codeServices()[$base])) {
            for ($n = 2; null !== $store->serviceByKey($base . '_' . $n) || isset(Config::codeServices()[$base . '_' . $n]); ++$n);
            $data['skey'] = substr($base, 0, 56) . '_' . $n;
        }

        return $store->saveService(0, $data);
    }

    /** Origin of a service: code, preset (bundled or own) or own service */
    public static function origin(array $s): string
    {
        if (!empty($s['code'])) {
            return Ui::raw('consent_kit_origin_code');
        }
        $p = '' !== (string) $s['preset'] ? Presets::get((string) $s['preset']) : null;
        if (null !== $p) {
            return ('own' === ($p['origin'] ?? '') ? Ui::raw('consent_kit_origin_own_preset') : Ui::raw('consent_kit_origin_preset')) . ': ' . (string) $p['name'];
        }

        return Ui::raw('consent_kit_origin_own');
    }
}
