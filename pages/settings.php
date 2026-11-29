<?php

/**
 * Settings of the banner (Schema::SETTING_DEFAULTS). Keys fixed in code (Config::fixedSettings()) are read-only.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;

$csrf = CsrfToken::factory('consent_kit_settings');
$store = Ports::store();
$fixed = Config::fixedSettings();
$languages = Ports::texts()->languages() ?: [Ports::texts()->defaultLanguage()];

/** Choices: setting => [value => lang key] */
$choices = [
    'layout' => ['box', 'bar', 'modal', 'offcanvas'],
    'position' => ['bottom-left', 'bottom-right', 'top-left', 'top-right'],
    'theme' => ['site', 'light', 'dark', 'auto'],
    'open_mode' => ['always', 'on_demand', 'never'],
    'gpc' => ['reject', 'ask', 'ignore'],
    'gcm' => ['auto', 'off'],
];
/** Own texts as JSON {"de": {"accept_all": "…", "group_statistics": "…"}} – invalid JSON keeps the stored texts */
$parseTexts = static function (string $json, array $old): array {
    if ('' === trim($json)) {
        return [];
    }
    $d = json_decode($json, true);
    if (!is_array($d)) {
        return $old;
    }
    $out = [];
    foreach ($d as $lang => $texts) {
        if (is_string($lang) && preg_match('~^[a-z]{2}(-[a-z]{2})?$~i', $lang) && is_array($texts)) {
            foreach ($texts as $k => $t) {
                if (is_string($k) && preg_match('~^[a-z_]{1,60}$~', $k) && is_scalar($t) && '' !== trim((string) $t)) {
                    $out[strtolower($lang)][$k] = mb_substr(trim((string) $t), 0, 2000);
                }
            }
        }
    }

    return $out;
};

/** Numbers: setting => [min, max, step] */
$numbers = ['days' => [1, 400, 1], 'retention' => [0, 36500, 1], 'gcm_wait' => [0, 10000, 50]];
$links = ['privacy', 'imprint'];

if ('save' === Request::post('func', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } else {
        $in = (array) Request::post('s', 'array', []);
        $stored = $store->settings();
        $new = [];
        foreach (Schema::SETTING_DEFAULTS as $k => $default) {
            if (array_key_exists($k, $fixed)) {
                if (array_key_exists($k, $stored)) {
                    $new[$k] = $stored[$k];   // fixed in code: keep what is stored, the code wins anyway
                }
                continue;
            }
            $new[$k] = match (true) {
                isset($choices[$k]) => in_array((string) ($in[$k] ?? ''), $choices[$k], true) ? (string) $in[$k] : $default,
                isset($numbers[$k]) => max($numbers[$k][0], min($numbers[$k][1], (int) ($in[$k] ?? $default))),
                in_array($k, $links, true) => mb_substr(trim((string) ($in[$k] ?? '')), 0, 500),
                'intro' === $k => array_filter(array_map(static fn (mixed $t): string => mb_substr(trim(str_replace("\r\n", "\n", (string) $t)), 0, 1000),
                    array_intersect_key((array) ($in['intro'] ?? []), array_flip($languages))), static fn (string $t): bool => '' !== $t),
                'texts' === $k => $parseTexts((string) ($in['texts'] ?? ''), (array) ($stored['texts'] ?? [])),
                is_bool($default) => !empty($in[$k]),
                default => $default,
            };
        }
        $store->saveSettings($new);
        echo Message::success(Ui::t('consent_kit_settings_saved'));
    }
}

echo Message::info(Ui::t('consent_kit_legal_notice'));

$v = Consent::settings();
if ([] !== $fixed) {
    echo Message::info(Ui::t('consent_kit_settings_fixed', implode(', ', array_keys($fixed))));
}
if (!$v['trigger'] && !$v['footer_link']) {
    echo Message::warning(Ui::t('consent_kit_warn_no_revoke'));
}

$fixedNote = static fn (string $k): string => array_key_exists($k, $fixed) ? Ui::t('consent_kit_fixed_in_code') : '';
$field = static function (string $k) use ($v, $choices, $numbers, $links, $fixed, $fixedNote): string {
    $id = 'ck-set-' . $k;
    $dis = array_key_exists($k, $fixed);
    $note = trim((I18n::hasMsg('consent_kit_set_' . $k . '_note') ? Ui::t('consent_kit_set_' . $k . '_note') : '') . ' ' . $fixedNote($k));
    if (isset($choices[$k])) {
        $opts = [];
        foreach ($choices[$k] as $c) {
            $opts[$c] = Ui::raw('consent_kit_set_' . $k . '_' . str_replace('-', '_', $c));
        }

        return Ui::field(Ui::t('consent_kit_set_' . $k), Ui::select('s[' . $k . ']', $opts, (string) $v[$k], $id, ['disabled' => $dis]), $id, $note);
    }
    if (isset($numbers[$k])) {
        [$min, $max, $step] = $numbers[$k];

        return Ui::field(Ui::t('consent_kit_set_' . $k), Ui::input('s[' . $k . ']', (string) (int) $v[$k], $id, ['type' => 'number', 'min' => $min, 'max' => $max, 'step' => $step, 'disabled' => $dis]), $id, $note);
    }
    if (in_array($k, $links, true)) {
        return Ui::field(Ui::t('consent_kit_set_' . $k), Ui::input('s[' . $k . ']', (string) $v[$k], $id, ['placeholder' => Ui::raw('consent_kit_link_placeholder'), 'spellcheck' => 'false', 'disabled' => $dis]), $id, $note);
    }

    return Ui::field('', Ui::check('s[' . $k . ']', (bool) $v[$k], Ui::t('consent_kit_set_' . $k), $dis), '', $note);
};

$intro = '';
foreach ($languages as $l) {
    $id = 'ck-set-intro-' . $l;
    $intro .= Ui::field(Ui::t('consent_kit_set_intro', strtoupper($l)), Ui::textarea('s[intro][' . $l . ']', (string) ($v['intro'][$l] ?? ''), $id, 3, ['maxlength' => 1000, 'disabled' => array_key_exists('intro', $fixed)]), $id,
        trim(($l === $languages[0] ? Ui::t('consent_kit_set_intro_note') : '') . ' ' . $fixedNote('intro')));
}

$groups = [
    'consent_kit_set_h_display' => ['layout', 'position', 'theme', 'open_mode', 'only_needed', 'banner_groups', 'summary', 'dismiss', 'footer_link', 'trigger'],
    'consent_kit_set_h_legal' => ['privacy', 'imprint'],
    'consent_kit_set_h_consent' => ['days', 'retention', 'reload', 'consent_id'],
    'consent_kit_set_h_signals' => ['gpc', 'gcm', 'gcm_redaction', 'gcm_passthrough', 'gcm_wait'],
    'consent_kit_set_h_advanced' => ['auto_embeds'],
];
$body = '';
foreach ($groups as $h => $keys) {
    $html = implode('', array_map($field, $keys));
    if ('consent_kit_set_h_display' === $h) {
        $html .= $intro;
    }
    if ('consent_kit_set_h_advanced' === $h) {
        $json = [] !== (array) ($v['texts'] ?? []) ? (string) json_encode($v['texts'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        $html .= Ui::field(Ui::t('consent_kit_set_texts'), Ui::textarea('s[texts]', $json, 'ck-set-texts', 8, ['disabled' => array_key_exists('texts', $fixed)]), 'ck-set-texts', trim(Ui::t('consent_kit_set_texts_note') . ' ' . $fixedNote('texts')));
    }
    $body .= Ui::section(Ui::raw($h), $html);
}

echo Ui::form($csrf, 'save', $body . '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary') . '</p>');
