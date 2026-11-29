<?php

/**
 * Design of the banner: colours (light + dark) and sizes as --ck-* variables. Empty = derived from the design of the
 * website (Design::derived(), shown as placeholder); only differences are stored. Contrast check after WCAG 2.2 AA.
 * Live preview: the real <consent-kit preview> of the core (Consent::previewConfig – no cookie, no log); assets/design.mjs
 * (loaded by ConsentKitAddon::boot only here) adds colour pickers, sets the --ck-* variables on the preview via CSSOM and
 * updates contrast check and CSS. Without JavaScript the text fields work as before.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Design;
use Klxm\ConsentKitBase\Ports;
use Redaxo\Core\Core;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\View\Component\BadgeVariant;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_design');
$store = Ports::store();
$fixed = Design::clean(Config::fixedDesign());

$func = Request::post('func', 'string', '');
if ('' !== $func) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } elseif ('reset' === $func) {
        $store->set('design', []);
        echo Message::success(Ui::t('consent_kit_design_reset_done'));
    } elseif ('save' === $func) {
        $derived = Design::derived();
        $in = Design::clean((array) Request::post('v', 'array', []));
        // only differences from the derived values; keys fixed in code are not stored
        $save = array_filter(array_diff_key($in, $fixed), static fn (mixed $x, string $k): bool => (string) $x !== (string) ($derived[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        $store->set('design', Design::clean($save));
        $fails = array_filter(Design::checks(), static fn (array $c): bool => !$c['ok']);
        echo [] === $fails ? Message::success(Ui::t('consent_kit_design_saved')) : Message::warning(Ui::t('consent_kit_design_saved_fails', count($fails)));
    }
}

$derived = Design::derived();
$stored = Design::clean((array) $store->get('design', []));
$values = Design::values();
if ([] !== $fixed) {
    echo Message::info(Ui::t('consent_kit_design_fixed', implode(', ', array_keys($fixed))));
}

$colors = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_d_color') . '</th><th>' . Ui::t('consent_kit_d_light') . '</th><th>' . Ui::t('consent_kit_d_dark') . '</th></tr></thead><tbody>';
foreach (Design::COLORS as $k => [$label]) {
    $colors .= '<tr><th scope="row">' . Ui::core($label) . '<br><code>--ck-' . escape(str_replace('_', '-', $k)) . '</code></th>';
    foreach (['' => 'consent_kit_d_light', '@dark' => 'consent_kit_d_dark'] as $m => $mode) {
        $key = $k . $m;
        $id = 'ck-c-' . $k . ('' === $m ? '' : '-dark');
        $isFixed = isset($fixed[$key]);
        $var = '--ck-' . ('' === $m ? '' : 'dark-') . str_replace('_', '-', $k);
        $aria = Ui::coreRaw($label) . ' (' . Ui::raw($mode) . ')';
        // fixed in code: native colour field (disabled) shows the value; otherwise design.mjs adds a colour picker and
        // a button „Website-Wert“ next to the text field (without JavaScript the text field alone)
        $colors .= '<td data-title="' . Ui::t($mode) . '"><div class="rex-input-group">'
            . ($isFixed ? '<span class="rex-input-group-text"><input type="color" value="' . escape((string) $values[$key]) . '" disabled aria-hidden="true" tabindex="-1"></span>' : '')
            . Ui::input('v[' . $key . ']', (string) ($isFixed ? $fixed[$key] : ($stored[$key] ?? '')), $id, ['placeholder' => (string) $derived[$key], 'maxlength' => 7, 'pattern' => '#[0-9A-Fa-f]{6}',
                'spellcheck' => 'false', 'autocomplete' => 'off', 'disabled' => $isFixed, 'aria-label' => $aria,
                'data-ck-key' => $key, 'data-ck-var' => $var, 'data-ck-derived' => (string) $derived[$key], 'data-ck-color' => !$isFixed,
                'data-ck-picker-label' => Ui::raw('consent_kit_d_picker', $aria), 'data-ck-clear-label' => Ui::raw('consent_kit_d_site_value'),
                'data-ck-clear-title' => Ui::raw('consent_kit_d_site_value_title', (string) $derived[$key])])
            . '</div>' . ($isFixed ? '<small>' . Ui::t('consent_kit_fixed_in_code') . '</small>' : '') . '</td>';
    }
    $colors .= '</tr>';
}
$colors .= '</tbody></table>';

$sizes = '';
foreach (Design::SIZES as $k => [$label, $unit, $min, $max, $step]) {
    $id = 'ck-s-' . $k;
    $isFixed = isset($fixed[$k]);
    $sizes .= Ui::field(Ui::core($label) . ' (' . escape($unit) . ')', Ui::input('v[' . $k . ']', isset($fixed[$k]) ? (string) $fixed[$k] : (isset($stored[$k]) ? (string) $stored[$k] : ''), $id,
        ['type' => 'number', 'min' => $min, 'max' => $max, 'step' => $step, 'placeholder' => (string) $derived[$k], 'disabled' => $isFixed,
            'data-ck-key' => $k, 'data-ck-var' => '--ck-' . str_replace('_', '-', $k), 'data-ck-unit' => $unit, 'data-ck-derived' => (string) $derived[$k]]), $id,
        Ui::t('consent_kit_d_derived', (string) $derived[$k] . $unit) . ($isFixed ? ' ' . Ui::t('consent_kit_fixed_in_code') : ''));
}

$checks = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_d_combination') . '</th><th>' . Ui::t('consent_kit_d_mode') . '</th><th>' . Ui::t('consent_kit_d_colors') . '</th><th>'
    . Ui::t('consent_kit_d_ratio') . '</th><th>' . Ui::t('consent_kit_d_result') . '</th></tr></thead><tbody>';
$pairs = [];
foreach (['', '@dark'] as $m) {
    foreach (Design::CHECKS as [$fg, $bg]) {
        $pairs[] = [$fg . $m, $bg . $m];
    }
}
foreach (Design::checks() as $i => $c) {
    $min = number_format((float) $c['min'], 1, ',', '');
    // data-ck-*: design.mjs recalculates ratio and result while typing (same formula as Color::contrast)
    $checks .= '<tr' . Ui::attrs(['data-ck-fg' => $pairs[$i][0] ?? null, 'data-ck-bg' => $pairs[$i][1] ?? null, 'data-ck-min' => (string) $c['min']]) . '><td data-title="' . Ui::t('consent_kit_d_combination') . '">' . Ui::core((string) $c['label']) . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_mode') . '">' . Ui::t('light' === $c['mode'] ? 'consent_kit_d_light' : 'consent_kit_d_dark') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_colors') . '" data-ck-pair><code>' . escape((string) $c['fg']) . '</code> / <code>' . escape((string) $c['bg']) . '</code></td>'
        . '<td data-title="' . Ui::t('consent_kit_d_ratio') . '" class="rex-table-number" data-ck-ratio>' . escape(number_format((float) $c['ratio'], 2, ',', '')) . ' : 1</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_result') . '"' . Ui::attrs(['data-ck-result' => true, 'data-ok' => Ui::raw('consent_kit_d_ok'), 'data-fail' => Ui::raw('consent_kit_d_fail', $min)]) . '>' . ($c['ok'] ? Ui::badge(Ui::raw('consent_kit_d_ok'), BadgeVariant::Success) : Ui::badge(Ui::raw('consent_kit_d_fail', $min), BadgeVariant::Danger)) . '</td></tr>';
}
$checks .= '</tbody></table>';

$css = "consent-kit, consent-embed {\n";
foreach (Design::COLORS as $k => $_) {
    $css .= '  --ck-' . str_replace('_', '-', $k) . ': ' . $values[$k] . ";\n  --ck-dark-" . str_replace('_', '-', $k) . ': ' . $values[$k . '@dark'] . ";\n";
}
$css .= '}';

// Preview: real banner (texts in the language of the backend, otherwise the start language; services of the website)
$preview = Consent::previewConfig();
// consent.js imports cfg.ui relative to its own address: addresses relative to the backend (../assets/…) become absolute paths
$path = (string) parse_url(Core::getRequest()->getRequestUri(), PHP_URL_PATH);
$basePath = substr($path, 0, (int) strrpos($path, '/'));
foreach (['ui', 'css', 'endpoint', 'code'] as $k) {
    $u = (string) $preview[$k];
    if ('' !== $u && !preg_match('~^(?:[a-z][a-z0-9+.-]*:|/)~i', $u)) {
        $parts = [];
        foreach (explode('/', rtrim($basePath, '/') . '/' . $u) as $seg) {
            if ('..' === $seg) {
                array_pop($parts);
            } elseif ('.' !== $seg && ('' !== $seg || [] === $parts)) {
                $parts[] = $seg;
            }
        }
        $preview[$k] = implode('/', $parts);
    }
}
$layout = in_array($preview['layout'], ['box', 'bar', 'modal', 'offcanvas'], true) ? (string) $preview['layout'] : 'box';
$embedService = null;
foreach ($preview['groups'] as $g) {
    foreach ($g['services'] as $sv) {
        if (!$g['required'] && [] !== ($sv['embed'] ?? [])) {
            $embedService = (string) $sv['key'];
            break 2;
        }
    }
}
$toggle = static function (string $name, string $label, array $options, string $current): string {
    $out = '<div class="rex-button-group" data-size="sm" role="group" aria-label="' . escape($label) . '">';
    foreach ($options as $value => $text) {
        $out .= '<button type="button" class="rex-button" data-size="sm"' . Ui::attrs(['data-ck-preview-' . $name => $value, 'aria-pressed' => $value === $current ? 'true' : 'false']) . '>' . escape($text) . '</button>';
    }

    return $out . '</div>';
};
$previewBody = '<p class="rex-field-note" data-ck-preview-nojs>' . Ui::t('consent_kit_d_preview_nojs') . '</p>'
    . '<div data-ck-preview hidden>'
    . '<div class="rex-button-toolbar" role="group" aria-label="' . Ui::t('consent_kit_d_preview_tools') . '">'
    . $toggle('view', Ui::raw('consent_kit_d_preview_view'), ['banner' => Ui::raw('consent_kit_d_preview_banner'), 'settings' => Ui::raw('consent_kit_d_preview_settings')], 'banner')
    . $toggle('theme', Ui::raw('consent_kit_d_preview_theme'), ['light' => Ui::raw('consent_kit_d_light'), 'dark' => Ui::raw('consent_kit_d_dark')], 'light')
    . $toggle('layout', Ui::raw('consent_kit_d_preview_layout'), ['box' => Ui::raw('consent_kit_d_preview_box'), 'bar' => Ui::raw('consent_kit_d_preview_bar'),
        'modal' => Ui::raw('consent_kit_d_preview_modal'), 'offcanvas' => Ui::raw('consent_kit_d_preview_offcanvas')], $layout)
    . '</div>'
    . '<p class="rex-field-note">' . Ui::t('consent_kit_d_preview_note', (string) $preview['lang']) . '</p>'
    . '<div class="rex-grid" data-ck-stage><consent-kit preview' . Ui::attrs(['layout' => $layout, 'theme' => 'light']) . '></consent-kit>'
    . (null !== $embedService ? '<consent-embed' . Ui::attrs(['service' => $embedService, 'theme' => 'light', 'ratio' => '16/9']) . '><template><p>' . Ui::t('consent_kit_d_preview_embed') . '</p></template></consent-embed>' : '')
    . '</div></div>'
    // configuration as data for consent.js of the core (not executed – no inline code); cfg.preview: no cookie, no log
    . '<script type="application/json" id="cms-consent-config">' . json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';

$form = Ui::form($csrf, 'save', Ui::section(Ui::raw('consent_kit_d_colors_title'), '<p class="rex-field-note">' . Ui::t('consent_kit_d_colors_note') . '</p>' . $colors)
    . Ui::section(Ui::raw('consent_kit_d_sizes_title'), $sizes)
    . '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary') . '</p>', ['novalidate' => true, 'data-ck-design' => true])
    . Ui::form($csrf, 'reset', '<p>' . Ui::button(Ui::t('consent_kit_design_reset'), '', ['data-confirm' => Ui::raw('consent_kit_design_reset_confirm')]) . '</p>');

// core grid: form and preview side by side from the breakpoint xl on, stacked below
echo '<div class="rex-grid"><div data-span="12 xl:7">' . $form . '</div><div data-span="12 xl:5">'
    . Ui::section(Ui::raw('consent_kit_d_preview_title'), $previewBody) . '</div></div>';
echo Ui::section(Ui::raw('consent_kit_d_contrast_title'), $checks, table: true);
echo Ui::section(Ui::raw('consent_kit_d_css_title'), '<p class="rex-field-note">' . Ui::t('consent_kit_d_css_note') . '</p><pre><code data-ck-css>' . escape($css) . '</code></pre>', true, true);
