<?php

namespace Klxm\ConsentKit\Backend;

use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Redaxo\Core\Filesystem\Url;
use Throwable;

use function Redaxo\Core\View\escape;

/**
 * Status box of the page „Dienste“ (as in REDAXO 5): banner per website, legal links, warnings for „Necessary“,
 * incomplete services, withdrawal reachable, settings fixed in code. Each item: level (ok|warn|info) and HTML.
 */
final class Status
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const INFO = 'info';

    /** @return list<array{0: string, 1: string}> */
    public static function items(): array
    {
        $out = [];
        if (!Consent::enabled()) {
            return [[self::WARN, Ui::t('consent_kit_status_disabled')]];
        }
        $settingsUrl = Url::backendPage('consent_kit/settings');
        $settings = Consent::settings();

        $out[] = [self::OK, Ui::t('consent_kit_check_inject')];
        foreach (Compiler::domains() as $d => $label) {
            try {
                $b = Compiler::build((string) $d);
            } catch (Throwable $e) {
                $out[] = [self::WARN, escape((string) $label . ': ' . $e->getMessage())];
                continue;
            }
            $out[] = match (true) {
                !Consent::needed($b) => [self::INFO, Ui::t('consent_kit_status_none', (string) $label)],
                Consent::bannerless($b) => [self::INFO, Ui::t('consent_kit_status_bannerless', (string) $label)],
                default => [self::OK, Ui::t('consent_kit_status_banner', (string) $label, implode(', ', Consent::bannerRequired($b)))],
            };
            foreach (Consent::necessaryIssues($b) as $key => $why) {
                $out[] = [self::WARN, Ui::t('consent_kit_status_necessary', (string) $label, (string) $key, (string) $why)
                    . ' – <a href="' . escape(self::editUrl((string) $key)) . '">' . Ui::t('consent_kit_check_group') . '</a>'];
            }
        }
        foreach (['privacy' => 'consent_kit_set_privacy', 'imprint' => 'consent_kit_set_imprint'] as $k => $l) {
            [$href] = Consent::legal($k);
            $out[] = $href
                ? [self::OK, Ui::t('consent_kit_check_legal_ok', Ui::raw($l))]
                : [self::WARN, Ui::t('consent_kit_check_legal_missing', Ui::raw($l)) . ' – <a href="' . escape($settingsUrl) . '">' . Ui::t('consent_kit_check_set_link') . '</a>'];
        }
        $incomplete = [];
        foreach (Config::services(true) as $s) {
            if (!Compiler::isComplete($s)) {
                $incomplete[] = '<a href="' . escape(self::editUrl((string) $s['skey'])) . '">' . escape((string) $s['name']) . '</a>';
            }
        }
        if ([] !== $incomplete) {
            $out[] = [self::WARN, Ui::t('consent_kit_check_incomplete') . ' ' . implode(', ', $incomplete)];
        }
        if (Consent::needed() && !$settings['trigger'] && !$settings['footer_link']) {
            $out[] = [self::WARN, Ui::t('consent_kit_warn_no_revoke') . ' <a href="' . escape($settingsUrl) . '">' . Ui::t('consent_kit_page_settings') . '</a>'];
        }
        foreach (Consent::health() as $msg => $_) {
            $out[] = [self::INFO, escape((string) $msg) . ' – <a href="' . escape($settingsUrl) . '">' . Ui::t('consent_kit_page_settings') . '</a>'];
        }
        $fixed = array_merge(array_keys(Config::codeServices()), array_keys(Config::fixedSettings() + Config::fixedDesign()));
        if ([] !== $fixed) {
            $out[] = [self::INFO, Ui::t('consent_kit_status_code', implode(', ', $fixed))];
        }

        return $out;
    }

    /** Something of the setup is still open: no legal link or no service at all (shows the „three steps“) */
    public static function needsSetup(): bool
    {
        if (!Consent::enabled()) {
            return false;
        }
        foreach (['privacy', 'imprint'] as $k) {
            if (!Consent::legal($k)[0]) {
                return true;
            }
        }

        return [] === Config::services();
    }

    /** Icon of a level (core icon font, colour by utility class) plus the level for screen readers */
    public static function icon(string $level): string
    {
        [$icon, $class, $label] = match ($level) {
            self::OK => ['fa-circle-check', 'rex-u-text-success', 'consent_kit_check_label_ok'],
            self::WARN => ['fa-triangle-exclamation', 'rex-u-text-warning', 'consent_kit_check_label_warn'],
            default => ['fa-circle-info', 'rex-u-text-muted', 'consent_kit_check_label_info'],
        };

        return '<i class="rex-icon fa-solid ' . $icon . ' ' . $class . '" aria-hidden="true"></i> <span class="rex-u-visually-hidden">' . Ui::t($label) . ':</span> ';
    }

    /** Editor of a service by key (database or code) */
    public static function editUrl(string $key): string
    {
        $s = Ports::store()->serviceByKey($key);
        if (isset(Config::codeServices()[$key]) || null === $s) {
            return Url::backendPage('consent_kit/services', ['func' => 'edit', 'key' => $key]);
        }

        return Url::backendPage('consent_kit/services', ['func' => 'edit', 'id' => (int) $s['id']]);
    }
}
