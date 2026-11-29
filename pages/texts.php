<?php

/**
 * Texts of the banner (as in REDAXO 5): per language of the website every text of the core (Consent::defaultTexts) plus
 * name and description of the groups. Placeholder = bundled text, empty = bundled text; only differences are stored in
 * the setting 'texts'. Older own intro texts (setting 'intro') move into texts[lang][intro] on saving.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_texts');
$store = Ports::store();
$fixed = Config::fixedSettings();
$textsFixed = array_key_exists('texts', $fixed);
$introFixed = array_key_exists('intro', $fixed);
$languages = Ports::texts()->languages() ?: [Ports::texts()->defaultLanguage()];
$names = [];
foreach (Language::getAll() as $l) {
    $names[strtolower($l->code)] = $l->name;
}

/** Sections of the texts (order as in REDAXO 5); keys of the core missing here land in „Weitere“ */
$sections = [
    'banner' => ['title', 'intro', 'accept_all', 'reject_all', 'settings', 'close', 'gpc_notice', 'trigger'],
    'dialog' => ['settings_title', 'settings_intro', 'save', 'always_active', 'group_toggle', 'services_count', 'services_count_one', 'show_details', 'hide_details', 'consent_info', 'consent_info_noid', 'withdraw', 'withdraw_note'],
    'details' => ['provider', 'privacy_policy', 'privacy_policy_of', 'third_country', 'imprint', 'storage', 'no_items', 'col_name', 'col_type', 'col_host', 'col_duration', 'col_purpose', 'new_tab'],
    'embed' => ['embed_title', 'embed_text', 'embed_once', 'embed_always', 'embed_settings', 'embed_unavailable'],
];

/** @return array<string, string> key => bundled text in $lang, groups included */
$defaults = static function (string $lang): array {
    $d = Consent::defaultTexts($lang);
    foreach (Schema::GROUPS as $gk => [$gname, $gdesc]) {
        $d['group_' . $gk] = Compiler::t($gname, $lang);
        $d['group_' . $gk . '_text'] = Compiler::t($gdesc, $lang);
    }

    return $d;
};

// ---------------------------------------------------------------- save

if ('save' === Request::post('func', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } elseif ($textsFixed) {
        echo Message::error(Ui::t('consent_kit_texts_fixed'));
    } else {
        $in = (array) Request::post('t', 'array', []);
        $settings = $store->settings();
        $texts = (array) ($settings['texts'] ?? []);
        $intro = (array) ($settings['intro'] ?? []);
        foreach ($languages as $lang) {
            $def = $defaults($lang);
            // keys unknown to this page (e.g. from an import) stay
            $own = array_diff_key((array) ($texts[$lang] ?? []), $def);
            foreach ($def as $k => $default) {
                if ('intro' === $k && $introFixed) {
                    continue;
                }
                $v = mb_substr(trim(str_replace("\r\n", "\n", (string) ($in[$lang][$k] ?? ''))), 0, 2000);
                if ('' !== $v && $v !== $default) {
                    $own[$k] = $v;
                }
            }
            $texts[$lang] = $own;
            if (!$introFixed) {
                unset($intro[$lang]);   // moved into texts[lang][intro]
            }
        }
        $settings['texts'] = array_filter($texts);
        $settings['intro'] = $intro;
        $store->saveSettings($settings);
        echo Message::success(Ui::t('consent_kit_texts_saved'));
    }
}

// ---------------------------------------------------------------- form

$stored = Consent::settings();
if ($textsFixed) {
    echo Message::info(Ui::t('consent_kit_texts_fixed'));
}

echo Message::info(Ui::raw('consent_kit_texts_intro'));
$body = '';
foreach ($languages as $i => $lang) {
    $def = $defaults($lang);
    $own = (array) ($stored['texts'][$lang] ?? []);
    if (!isset($own['intro']) && '' !== trim((string) ($stored['intro'][$lang] ?? ''))) {
        $own['intro'] = (string) $stored['intro'][$lang];
    }
    $groups = [];
    foreach (array_keys(Schema::GROUPS) as $gk) {
        $groups[] = 'group_' . $gk;
        $groups[] = 'group_' . $gk . '_text';
    }
    $all = $sections + ['groups' => $groups];
    $all['other'] = array_values(array_diff(array_keys($def), array_merge(...array_values($all))));

    $html = '';
    foreach ($all as $section => $keys) {
        $keys = array_values(array_filter($keys, static fn (string $k): bool => isset($def[$k])));
        if ([] === $keys) {
            continue;
        }
        $html .= '<h3>' . Ui::t('consent_kit_texts_' . $section) . '</h3>';
        foreach ($keys as $k) {
            $id = 'ck-text-' . $lang . '-' . $k;
            if (preg_match('~^group_([a-z]+)(_text)?$~', $k, $m) && isset(Schema::GROUPS[$m[1]])) {
                $label = Ui::t('' !== ($m[2] ?? '') ? 'consent_kit_text_group_text' : 'consent_kit_text_group_name', Ui::coreRaw(Schema::GROUPS[$m[1]][0]));
            } else {
                $label = I18n::hasMsg('consent_kit_text_' . $k) ? Ui::t('consent_kit_text_' . $k) : escape($k);
            }
            $attrs = ['placeholder' => $def[$k], 'lang' => $lang, 'disabled' => $textsFixed || ('intro' === $k && $introFixed)];
            $value = (string) ($own[$k] ?? '');
            $control = mb_strlen($def[$k]) > 70
                ? Ui::textarea('t[' . $lang . '][' . $k . ']', $value, $id, 3, $attrs)
                : Ui::input('t[' . $lang . '][' . $k . ']', $value, $id, $attrs);
            $html .= Ui::field($label . ' <code>' . escape($k) . '</code>', $control, $id);
        }
    }
    $title = ($names[$lang] ?? strtoupper($lang)) . ' (' . strtoupper($lang) . ')';
    $body .= Ui::section($title, $html, true, $i > 0);
}

echo Ui::form($csrf, 'save', $body . ($textsFixed ? '' : '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary') . '</p>'));
