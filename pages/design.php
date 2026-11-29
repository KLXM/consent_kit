<?php

/**
 * Design of the banner: colours (light + dark) and sizes as --ck-* variables. Empty = derived from the design of the
 * website (Design::derived(), shown as placeholder); only differences are stored. Contrast check after WCAG 2.2 AA.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Design;
use Klxm\ConsentKitBase\Ports;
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
        // native colour field (disabled) shows the effective colour without own styles
        $colors .= '<td data-title="' . Ui::t($mode) . '"><div class="rex-input-group">'
            . '<span class="rex-input-group-text"><input type="color" value="' . escape((string) $values[$key]) . '" disabled aria-hidden="true" tabindex="-1"></span>'
            . Ui::input('v[' . $key . ']', (string) ($isFixed ? $fixed[$key] : ($stored[$key] ?? '')), $id, ['placeholder' => (string) $derived[$key], 'maxlength' => 7, 'pattern' => '#[0-9A-Fa-f]{6}',
                'spellcheck' => 'false', 'autocomplete' => 'off', 'disabled' => $isFixed, 'aria-label' => Ui::coreRaw($label) . ' (' . Ui::raw($mode) . ')'])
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
        ['type' => 'number', 'min' => $min, 'max' => $max, 'step' => $step, 'placeholder' => (string) $derived[$k], 'disabled' => $isFixed]), $id,
        Ui::t('consent_kit_d_derived', (string) $derived[$k] . $unit) . ($isFixed ? ' ' . Ui::t('consent_kit_fixed_in_code') : ''));
}

$checks = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_d_combination') . '</th><th>' . Ui::t('consent_kit_d_mode') . '</th><th>' . Ui::t('consent_kit_d_colors') . '</th><th>'
    . Ui::t('consent_kit_d_ratio') . '</th><th>' . Ui::t('consent_kit_d_result') . '</th></tr></thead><tbody>';
foreach (Design::checks() as $c) {
    $min = number_format((float) $c['min'], 1, ',', '');
    $checks .= '<tr><td data-title="' . Ui::t('consent_kit_d_combination') . '">' . Ui::core((string) $c['label']) . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_mode') . '">' . Ui::t('light' === $c['mode'] ? 'consent_kit_d_light' : 'consent_kit_d_dark') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_colors') . '"><code>' . escape((string) $c['fg']) . '</code> / <code>' . escape((string) $c['bg']) . '</code></td>'
        . '<td data-title="' . Ui::t('consent_kit_d_ratio') . '" class="rex-table-number">' . escape(number_format((float) $c['ratio'], 2, ',', '')) . ' : 1</td>'
        . '<td data-title="' . Ui::t('consent_kit_d_result') . '">' . ($c['ok'] ? Ui::badge(Ui::raw('consent_kit_d_ok'), BadgeVariant::Success) : Ui::badge(Ui::raw('consent_kit_d_fail', $min), BadgeVariant::Danger)) . '</td></tr>';
}
$checks .= '</tbody></table>';

$css = "consent-kit, consent-embed {\n";
foreach (Design::COLORS as $k => $_) {
    $css .= '  --ck-' . str_replace('_', '-', $k) . ': ' . $values[$k] . ";\n  --ck-dark-" . str_replace('_', '-', $k) . ': ' . $values[$k . '@dark'] . ";\n";
}
$css .= '}';

echo Ui::form($csrf, 'save', Ui::section(Ui::raw('consent_kit_d_colors_title'), '<p class="rex-field-note">' . Ui::t('consent_kit_d_colors_note') . '</p>' . $colors)
    . Ui::section(Ui::raw('consent_kit_d_sizes_title'), $sizes)
    . '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary') . '</p>', ['novalidate' => true]);
echo Ui::form($csrf, 'reset', '<p>' . Ui::button(Ui::t('consent_kit_design_reset'), '', ['data-confirm' => Ui::raw('consent_kit_design_reset_confirm')]) . '</p>');
echo Ui::section(Ui::raw('consent_kit_d_contrast_title'), $checks, table: true);
echo Ui::section(Ui::raw('consent_kit_d_css_title'), '<p class="rex-field-note">' . Ui::t('consent_kit_d_css_note') . '</p><pre><code>' . escape($css) . '</code></pre>', true, true);
