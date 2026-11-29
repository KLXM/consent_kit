<?php

/**
 * Status: is the banner shown (per domain), warnings for "Necessary" services that load without consent, open points
 * of the setup (legal pages, incomplete services, withdrawal reachable) and the status lines of `consent:status`.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

if (!Consent::enabled()) {
    echo Message::warning(Ui::t('consent_kit_status_disabled'));
}

$settings = Consent::settings();
$notes = [];
if (Consent::enabled()) {
    foreach (Compiler::domains() as $d => $label) {
        $b = Compiler::build((string) $d);
        foreach (Consent::necessaryIssues($b) as $key => $why) {
            echo Message::warning(Ui::t('consent_kit_status_necessary', (string) $label, (string) $key, (string) $why));
        }
        $notes[] = match (true) {
            !Consent::needed($b) => Ui::t('consent_kit_status_none', (string) $label),
            Consent::bannerless($b) => Ui::t('consent_kit_status_bannerless', (string) $label),
            default => Ui::t('consent_kit_status_banner', (string) $label, implode(', ', Consent::bannerRequired($b))),
        };
    }
    foreach (['privacy' => 'consent_kit_set_privacy', 'imprint' => 'consent_kit_set_imprint'] as $k => $l) {
        [$href] = Consent::legal($k);
        if (!$href) {
            echo Message::warning(Ui::t('consent_kit_status_legal_missing', Ui::raw($l)));
        }
    }
    foreach (Config::services(true) as $s) {
        if (!Compiler::isComplete($s)) {
            echo Message::warning(Ui::t('consent_kit_status_incomplete', (string) $s['name']));
        }
    }
    if (Consent::needed() && !$settings['trigger'] && !$settings['footer_link']) {
        echo Message::warning(Ui::t('consent_kit_warn_no_revoke'));
    }
    foreach (Consent::health() as $msg => $_) {
        echo Message::info(escape((string) $msg));
    }
}
$code = array_keys(Config::codeServices());
$fixed = array_keys(Config::fixedSettings() + Config::fixedDesign());
if ([] !== $code || [] !== $fixed) {
    echo Message::info(Ui::t('consent_kit_status_code', implode(', ', array_merge($code, $fixed))));
}

if ([] !== $notes) {
    echo Ui::section(Ui::raw('consent_kit_status_banner_title'), '<ul>' . implode('', array_map(static fn (string $n): string => '<li>' . $n . '</li>', $notes)) . '</ul>');
}
echo Ui::section(Ui::raw('consent_kit_status_lines'), '<pre><code>' . escape(implode("\n", Consent::statusLines())) . '</code></pre>'
    . '<p class="rex-field-note">' . Ui::t('consent_kit_status_cli') . '</p>');
