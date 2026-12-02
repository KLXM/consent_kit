<?php

/**
 * Settings of the banner (Schema::SETTING_DEFAULTS). Keys fixed in code (Config::fixedSettings()) are read-only.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_settings');
$store = Ports::store();
$fixed = Config::fixedSettings();

/** Choices: setting => [value => lang key] */
$choices = [
    'layout' => ['box', 'bar', 'modal', 'offcanvas'],
    'position' => ['bottom-left', 'bottom-right', 'top-left', 'top-right'],
    'theme' => ['site', 'light', 'dark', 'auto'],
    'open_mode' => ['always', 'on_demand', 'never'],
    'gpc' => ['reject', 'ask', 'ignore'],
    'gcm' => ['auto', 'off'],
];
/** Numbers: setting => [min, max, step] */
$numbers = ['days' => [1, 400, 1], 'reject_days' => [0, 400, 1], 'retention' => [0, 36500, 1], 'gcm_wait' => [0, 10000, 50]];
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
                // page from the link picker (redaxo://ID) or an address (https://… or /path)
                in_array($k, $links, true) => (int) ($in[$k . '_article'] ?? 0) > 0
                    ? 'redaxo://' . (int) $in[$k . '_article']
                    : mb_substr(trim((string) ($in[$k . '_url'] ?? '')), 0, 500),
                // texts of the banner: page „Texte“
                in_array($k, ['intro', 'texts'], true) => (array) ($stored[$k] ?? []),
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
        // internal page with the link picker of the core, or an external address
        $cur = (string) $v[$k];
        $articleId = preg_match('~^(?:redaxo://|page:)?(\d+)$~', $cur, $m) ? (int) $m[1] : null;
        $picker = new \Redaxo\Core\Form\Widget\ArticleInput(name: 's[' . $k . '_article]', id: $id, articleId: $articleId, disabled: $dis);
        $url = Ui::input('s[' . $k . '_url]', null === $articleId ? $cur : '', $id . '-url', ['placeholder' => Ui::raw('consent_kit_link_url_placeholder'), 'spellcheck' => 'false', 'disabled' => $dis]);

        return Ui::field(Ui::t('consent_kit_set_' . $k), $picker->render() . '<div class="rex-field-note">' . Ui::t('consent_kit_link_or_url') . '</div>' . $url, $id, $note);
    }

    return Ui::field('', Ui::check('s[' . $k . ']', (bool) $v[$k], Ui::t('consent_kit_set_' . $k), $dis), '', $note);
};

$groups = [
    'consent_kit_set_h_display' => ['layout', 'position', 'theme', 'open_mode', 'only_needed', 'banner_groups', 'summary', 'dismiss', 'footer_link', 'trigger'],
    'consent_kit_set_h_legal' => ['privacy', 'imprint'],
    'consent_kit_set_h_consent' => ['days', 'reject_days', 'retention', 'reload', 'consent_id'],
    'consent_kit_set_h_signals' => ['gpc', 'gcm', 'gcm_redaction', 'gcm_passthrough', 'gcm_wait'],
    'consent_kit_set_h_advanced' => ['auto_embeds', 'video_poster'],
];
$body = '';
foreach ($groups as $h => $keys) {
    $html = implode('', array_map($field, $keys));
    if ('consent_kit_set_h_display' === $h) {
        $html .= Ui::field('', '<p>' . Ui::raw('consent_kit_set_texts_moved', escape(Url::backendPage('consent_kit/texts'))) . '</p>');
    }
    $body .= Ui::section(Ui::raw($h), $html);
}

echo Ui::form($csrf, 'save', $body . '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary') . '</p>');
