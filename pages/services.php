<?php

/**
 * Services (as in REDAXO 5): setup steps and status box, one table with a header row per group, status switch,
 * order within the group, edit and delete; „Dienst hinzufügen“ as a view of its own (presets as cards with search
 * and group filter, server side) and the editor for all fields. Export/import and „ask everybody again“: page „Werkzeuge“.
 */

use Klxm\ConsentKit\Backend\ServiceInput;
use Klxm\ConsentKit\Backend\Status;
use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\CodeGuard;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Presets;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Action;
use Redaxo\Core\View\Component\Actions;
use Redaxo\Core\View\Component\Alert;
use Redaxo\Core\View\Component\AlertType;
use Redaxo\Core\View\Component\BadgeVariant;
use Redaxo\Core\View\Component\Button;
use Redaxo\Core\View\Component\ButtonGroup;
use Redaxo\Core\View\Component\ButtonSize;
use Redaxo\Core\View\Component\ButtonVariant;
use Redaxo\Core\View\Component\Breakpoint;
use Redaxo\Core\View\Component\Grid;
use Redaxo\Core\View\Component\GridColumn;
use Redaxo\Core\View\Component\GridColumnRule;
use Redaxo\Core\View\Component\GridColumnWidth;
use Redaxo\Core\View\Component\GridGap;
use Redaxo\Core\View\Component\GridLayoutSplit;
use Redaxo\Core\View\Component\GridLayoutTiles;
use Redaxo\Core\View\Component\GridTileSize;
use Redaxo\Core\View\Component\IconName;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Component\StatusToggle;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\HtmlAttributes;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_services');
$store = Ports::store();
$adminLang = Ports::texts()->adminLanguage();
$view = Request::get('func', 'string', '');
$id = Request::get('id', 'int', 0);
$codeKey = Request::get('key', 'string', '');
$errors = [];
$posted = null;

// ---------------------------------------------------------------- actions (POST)

$func = Request::post('func', 'string', '');
if ('' !== $func) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } else {
        try {
            $postId = Request::post('id', 'int', 0);
            switch ($func) {
                case 'toggle':
                    $s = $store->service($postId);
                    if (null === $s) {
                        echo Message::error(Ui::t('consent_kit_service_missing'));
                    } elseif (!$s['active'] && !Compiler::isComplete($s)) {
                        echo Message::error(Ui::t('consent_kit_service_incomplete_cannot', (string) $s['name']));
                    } else {
                        $store->saveService($s['id'], ['active' => !$s['active']]);
                        echo Message::success(Ui::t($s['active'] ? 'consent_kit_service_off' : 'consent_kit_service_on', (string) $s['name']));
                    }
                    break;

                case 'up':
                case 'down':
                    // order within the group: swap with the neighbour, then number the group 1…n (stored services only)
                    $s = $store->service($postId);
                    if (null === $s) {
                        echo Message::error(Ui::t('consent_kit_service_missing'));
                        break;
                    }
                    $group = array_values(array_filter($store->services(), static fn (array $x): bool => $x['grp'] === $s['grp']));
                    $pos = array_search($s['id'], array_column($group, 'id'), true);
                    $to = false === $pos ? false : $pos + ('up' === $func ? -1 : 1);
                    if (false !== $to && isset($group[$to])) {
                        [$group[$pos], $group[$to]] = [$group[$to], $group[$pos]];
                        foreach ($group as $n => $x) {
                            if ((int) $x['prio'] !== $n + 1) {
                                $store->saveService((int) $x['id'], ['prio' => $n + 1]);
                            }
                        }
                        echo Message::success(Ui::t('consent_kit_moved', (string) $s['name']));
                    }
                    break;

                case 'delete':
                    $s = $store->service($postId);
                    if (null !== $s) {
                        $store->deleteService($s['id']);
                        echo Message::success(Ui::t('consent_kit_service_deleted', (string) $s['name']));
                    }
                    $view = '';
                    break;

                case 'create_preset':
                    $newId = ServiceInput::fromPreset(Request::post('preset', 'string', ''));
                    if (null === $newId) {
                        echo Message::error(Ui::t('consent_kit_preset_missing'));
                        $view = 'add';
                    } else {
                        echo Message::success(Ui::t('consent_kit_preset_created'));
                        $view = 'edit';
                        $id = $newId;
                    }
                    break;

                case 'save':
                    $old = $postId > 0 ? $store->service($postId) : null;
                    if ($postId > 0 && null === $old) {
                        echo Message::error(Ui::t('consent_kit_service_missing'));
                        $view = '';
                        break;
                    }
                    [$data, $errors] = ServiceInput::parse((array) Request::post('s', 'array', []), $old);
                    $view = 'edit';
                    if ([] !== $errors) {
                        $posted = ServiceInput::probe($data, $old);
                        $id = $postId;
                    } else {
                        $id = $store->saveService($postId, $data);
                        echo Message::success(Ui::t('consent_kit_service_saved'));
                    }
                    break;
            }
        } catch (Throwable $e) {
            echo Message::error(escape($e->getMessage()));
        }
    }
}

$backButton = static fn (): string => (string) new Button(Ui::raw('consent_kit_back'), Url::currentBackendPage(), IconName::Back, size: ButtonSize::Small)->render();

// ---------------------------------------------------------------- editor

if ('edit' === $view) {
    $readonly = false;
    if ('' !== $codeKey) {
        $s = Config::codeServices()[$codeKey] ?? null;
        $readonly = true;
    } else {
        $s = $posted ?? ($id > 0 ? $store->service($id) : ServiceInput::blank());
    }
    if (null === $s) {
        echo Message::error(Ui::t('consent_kit_service_missing'));
        $view = '';
    }
}

if ('edit' === $view && isset($s)) {
    $sid = (int) ($s['id'] ?? 0);
    $err = static fn (string $k): string => $errors[$k] ?? '';
    $domains = Compiler::domains();
    $preset = '' !== (string) $s['preset'] ? Presets::get((string) $s['preset']) : null;

    echo '<p>' . $backButton() . '</p>';
    if ($readonly) {
        echo Message::info(Ui::t('consent_kit_service_from_code'));
    }
    if ([] !== $errors) {
        echo Message::error(Ui::t('consent_kit_check_fields') . '<ul>' . implode('', array_map(static fn (string $m): string => '<li>' . escape($m) . '</li>', $errors)) . '</ul>');
    } elseif ($sid > 0 && !Compiler::isComplete($s)) {
        echo Message::warning(Ui::t('consent_kit_service_incomplete'));
    }
    if (!empty($s['embed_only']) && [] === $errors) {
        try {
            $c = Compiler::compile($s, (string) array_key_first($domains), Ports::texts()->defaultLanguage());
            $eo = array_diff_key((array) ($c['_eo'] ?? []), ['flag' => true]);
            if (null !== $c && [] !== $eo) {
                echo Message::info(Ui::t('consent_kit_embed_only_issues', implode('; ', array_map('strval', $eo))));
            }
        } catch (Throwable) {
        }
    }

    // general
    $general = Ui::field(Ui::t('consent_kit_f_name') . ' <span class="rex-field-required">*</span>', Ui::input('s[name]', (string) $s['name'], 'ck-name', ['maxlength' => 190, 'required' => true]), 'ck-name', '', $err('name'))
        . Ui::field(Ui::t('consent_kit_f_key'), Ui::input('s[skey]', (string) $s['skey'], 'ck-key', ['pattern' => '[a-z0-9_]{1,60}', 'spellcheck' => 'false', 'autocomplete' => 'off', 'required' => true])
            . ($sid > 0 ? Ui::check('s[change_key]', false, Ui::t('consent_kit_f_change_key')) : ''), 'ck-key', Ui::t('consent_kit_f_key_note'), $err('skey'))
        . Ui::field(Ui::t('consent_kit_f_group'), Ui::select('s[grp]', array_map(static fn (array $g): string => Ui::coreRaw($g[0]), Schema::GROUPS), (string) $s['grp'], 'ck-grp'), 'ck-grp')
        . Ui::field(Ui::t('consent_kit_f_status'), Ui::check('s[active]', (bool) $s['active'], Ui::t('consent_kit_f_active'))
            . Ui::check('s[embed_only]', (bool) $s['embed_only'], Ui::t('consent_kit_f_embed_only')), '', Ui::t('consent_kit_f_embed_only_note'));
    if (count($domains) > 1) {
        $checks = '';
        foreach ($domains as $did => $label) {
            $checks .= Ui::check('s[hosts][]', [] === $s['hosts'] || in_array((string) $did, $s['hosts'], true), escape((string) $label), false, (string) $did);
        }
        $general .= Ui::field(Ui::t('consent_kit_f_hosts'), $checks, '', Ui::t('consent_kit_f_hosts_note'));
    }
    $general .= Ui::field(Ui::t('consent_kit_f_provider'), Ui::textarea('s[provider]', (string) $s['provider'], 'ck-provider', 2), 'ck-provider')
        . Ui::field(Ui::t('consent_kit_f_privacy_url'), Ui::input('s[privacy_url]', (string) $s['privacy_url'], 'ck-privacy', ['type' => 'url', 'placeholder' => 'https://']), 'ck-privacy', '', $err('privacy_url'))
        . Ui::field(Ui::t('consent_kit_f_third_country'), Ui::input('s[third_country]', (string) $s['third_country'], 'ck-tc', ['maxlength' => 190]), 'ck-tc', Ui::t('consent_kit_f_third_country_note'))
        . Ui::field(Ui::t('consent_kit_f_description_de'), Ui::textarea('s[description_de]', (string) ($s['description']['de'] ?? ''), 'ck-desc-de', 3), 'ck-desc-de')
        . Ui::field(Ui::t('consent_kit_f_description_en'), Ui::textarea('s[description_en]', (string) ($s['description']['en'] ?? ''), 'ck-desc-en', 3), 'ck-desc-en');
    if (null !== $preset) {
        $origin = Ui::t('consent_kit_from_preset', (string) $preset['name']) . ('' !== (string) $s['verified'] ? ' · ' . Ui::t('consent_kit_verified', (string) $s['verified']) : '');
        foreach ((array) $s['sources'] as $src) {
            $src = (string) $src;
            if (preg_match('~^https?://~i', $src)) {
                $origin .= '<br><a href="' . escape($src) . '" target="_blank" rel="noopener noreferrer">' . escape($src) . '</a>';
            }
        }
        if ('' !== ($note = Compiler::pick((array) $s['note'], $adminLang))) {
            $origin .= '<br>' . Ui::t('consent_kit_preset_note') . ' ' . escape($note);
        }
        $general .= Ui::field(Ui::t('consent_kit_origin'), '<p>' . $origin . '</p>');
    }

    // values for the placeholders of the code
    $paramsHtml = '';
    foreach ((array) $s['param_defs'] as $d) {
        $k = (string) ($d['key'] ?? '');
        if ('' === $k) {
            continue;
        }
        $fid = 'ck-p-' . $k;
        $label = Compiler::pick((array) ($d['label'] ?? []), $adminLang) ?: $k;
        $paramsHtml .= Ui::field(escape($label) . ' <code>{{' . escape($k) . '}}</code>', Ui::input('s[params][' . $k . ']', (string) ($s['params'][$k] ?? ''), $fid,
            ['placeholder' => (string) ($d['placeholder'] ?? ''), 'pattern' => '' !== (string) ($d['pattern'] ?? '') ? (string) $d['pattern'] : null, 'spellcheck' => 'false', 'autocomplete' => 'off']), $fid, '', $err('param_' . $k));
    }

    // storage items as table rows, plus empty rows to add entries
    $units = array_map(static fn (string $l): string => Ui::coreRaw($l), Schema::UNITS);
    $types = array_map(static fn (string $l): string => Ui::coreRaw($l), Schema::ITEM_TYPES);
    $rows = array_values((array) $s['items']);
    $blank = ['type' => 'cookie', 'name' => '', 'host' => '', 'value' => '', 'unit' => 'days', 'purpose_de' => '', 'purpose_en' => ''];
    for ($n = 0; $n < 3; ++$n) {
        $rows[] = $blank + ['new' => true];
    }
    $itemsHtml = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_i_type') . '</th><th>' . Ui::t('consent_kit_i_name') . '</th><th>' . Ui::t('consent_kit_i_host') . '</th><th>'
        . Ui::t('consent_kit_i_duration') . '</th><th>' . Ui::t('consent_kit_i_unit') . '</th><th>' . Ui::t('consent_kit_i_purpose_de') . '</th><th>' . Ui::t('consent_kit_i_purpose_en') . '</th><th>' . Ui::t('consent_kit_i_remove') . '</th></tr></thead><tbody>';
    foreach ($rows as $i => $it) {
        $p = 's[items][' . $i . ']';
        $new = !empty($it['new']);
        $itemsHtml .= '<tr>'
            . '<td data-title="' . Ui::t('consent_kit_i_type') . '">' . Ui::select($p . '[type]', $types, (string) $it['type'], '', ['aria-label' => Ui::raw('consent_kit_i_type')]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_name') . '">' . Ui::input($p . '[name]', (string) $it['name'], '', ['aria-label' => Ui::raw('consent_kit_i_name'), 'spellcheck' => 'false', 'placeholder' => $new ? Ui::raw('consent_kit_i_new') : null]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_host') . '">' . Ui::input($p . '[host]', (string) $it['host'], '', ['aria-label' => Ui::raw('consent_kit_i_host'), 'spellcheck' => 'false', 'placeholder' => '.example.org']) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_duration') . '">' . Ui::input($p . '[value]', (string) $it['value'], '', ['type' => 'number', 'min' => 0, 'step' => 1, 'aria-label' => Ui::raw('consent_kit_i_duration')]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_unit') . '">' . Ui::select($p . '[unit]', $units, (string) $it['unit'], '', ['aria-label' => Ui::raw('consent_kit_i_unit')]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_purpose_de') . '">' . Ui::input($p . '[purpose_de]', (string) $it['purpose_de'], '', ['aria-label' => Ui::raw('consent_kit_i_purpose_de')]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_purpose_en') . '">' . Ui::input($p . '[purpose_en]', (string) $it['purpose_en'], '', ['aria-label' => Ui::raw('consent_kit_i_purpose_en')]) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_i_remove') . '">' . ($new ? '' : '<input type="checkbox" name="' . escape($p) . '[remove]" value="1" aria-label="' . Ui::t('consent_kit_i_remove_one', (string) $it['name']) . '">') . '</td>'
            . '</tr>';
    }
    $itemsHtml .= '</tbody></table>';

    // code fields
    $codeHtml = '<p class="rex-field-note">' . Ui::t('consent_kit_code_note') . '</p>';
    foreach (Schema::CODE_FIELDS as $f) {
        $codeHtml .= Ui::field(Ui::t('consent_kit_f_' . $f), Ui::textarea('s[' . $f . ']', (string) $s[$f], 'ck-' . $f, str_starts_with($f, 'html') ? 8 : 4, ['spellcheck' => 'false', 'autocomplete' => 'off']), 'ck-' . $f);
    }

    // advanced: consent mode, embeds, CSP, events, variants, placeholder definitions
    $gcm = '';
    foreach (Schema::GCM_SIGNALS as $sig) {
        $gcm .= Ui::check('s[gcm][]', in_array($sig, (array) $s['gcm'], true), '<code>' . escape($sig) . '</code>', false, $sig);
    }
    $adv = Ui::field(Ui::t('consent_kit_f_gcm'), $gcm, '', Ui::t('consent_kit_f_gcm_note'));
    $embedHosts = Ui::field(Ui::t('consent_kit_f_embed_hosts'), Ui::textarea('s[embed_hosts]', implode("\n", (array) $s['embed_hosts']), 'ck-embed', 3, ['spellcheck' => 'false', 'placeholder' => "youtube.com\nyoutube-nocookie.com"]), 'ck-embed', Ui::t('consent_kit_f_embed_hosts_note'));
    $codeLocked = !$readonly && !CodeGuard::allowed();
    $advCode = '';
    foreach (ServiceInput::CSP as $k => $dir) {
        $advCode .= Ui::field(Ui::t('consent_kit_f_csp', $dir), Ui::textarea('s[csp][' . $k . ']', implode("\n", (array) ($s['csp'][$k] ?? [])), 'ck-csp-' . $k, 2, ['spellcheck' => 'false', 'placeholder' => 'https://*.example.org']), 'ck-csp-' . $k, '', $err('csp_' . $k));
    }
    $advCode .= Ui::field(Ui::t('consent_kit_f_events'), Ui::textarea('s[events]', ServiceInput::json((array) $s['events']), 'ck-events', 4, ['spellcheck' => 'false', 'placeholder' => '[{"trigger": "click", "target": "a[href^=\"tel:\"]", "event": "lead"}]']), 'ck-events', Ui::t('consent_kit_f_events_note'), $err('events'))
        . Ui::field(Ui::t('consent_kit_f_variants'), Ui::textarea('s[variants]', ServiceInput::json((array) $s['variants']), 'ck-variants', 4, ['spellcheck' => 'false', 'placeholder' => '[{"domain": "", "lang": "en", "params": {"site_id": "7"}}]']), 'ck-variants', Ui::t('consent_kit_f_variants_note', implode(', ', array_keys($domains)), implode(', ', Compiler::languages())), $err('variants'))
        . Ui::field(Ui::t('consent_kit_f_param_defs'), Ui::textarea('s[param_defs]', ServiceInput::json((array) $s['param_defs']), 'ck-defs', 4, ['spellcheck' => 'false', 'placeholder' => '[{"key": "site_id", "label": {"de": "Website-ID", "en": "Site ID"}, "placeholder": "1", "pattern": "^[0-9]+$"}]']), 'ck-defs', Ui::t('consent_kit_f_param_defs_note'), $err('param_defs'));
    $advCode = $embedHosts . $advCode;
    // without the code permission: shown, but disabled (nothing is sent, CodeGuard keeps the stored values)
    $lockedNote = '<p class="rex-field-note">' . Ui::t('consent_kit_code_locked') . '</p>';
    if ($codeLocked) {
        $codeHtml = $lockedNote . '<fieldset disabled>' . $codeHtml . '</fieldset>';
        $advCode = $lockedNote . '<fieldset disabled>' . $advCode . '</fieldset>';
    }
    $adv .= $advCode;

    $title = $sid > 0 || $readonly ? (string) $s['name'] : Ui::raw('consent_kit_service_new');
    $body = Ui::section($title, $general)
        . ('' !== $paramsHtml ? Ui::section(Ui::raw('consent_kit_params'), $paramsHtml) : '')
        . Ui::section(Ui::raw('consent_kit_items'), '<p class="rex-field-note">' . Ui::t('consent_kit_items_note') . '</p>' . $itemsHtml)
        . Ui::section(Ui::raw('consent_kit_code'), $codeHtml, true)
        . Ui::section(Ui::raw('consent_kit_advanced'), $adv, true, true);

    if ($readonly) {
        // nothing is sent: the controls are disabled in a fieldset
        echo '<fieldset disabled>' . $body . '</fieldset>';
    } else {
        echo Ui::form($csrf, 'save', '<input type="hidden" name="id" value="' . $sid . '">' . $body
            . '<p>' . Ui::button(Ui::t('consent_kit_save'), 'primary')
            . ($sid > 0 ? ' <a class="rex-button" href="' . escape(Url::backendPage('consent_kit/tools', ['func' => 'export', 'id' => $sid] + CsrfToken::factory('consent_kit_tools')->getUrlParams())) . '">' . Ui::t('consent_kit_export_one') . '</a>' : '') . '</p>', ['novalidate' => true]);
        if ($sid > 0) {
            echo Ui::form($csrf, 'delete', '<input type="hidden" name="id" value="' . $sid . '">'
                . Ui::button(Ui::t('consent_kit_delete'), 'danger', ['data-size' => 'sm', 'data-confirm' => Ui::raw('consent_kit_delete_confirm', (string) $s['name'])]));
        }
    }

    return;
}

// ---------------------------------------------------------------- add a service: presets as cards (search and filter by GET)

$codeServices = Config::codeServices();

if ('add' === $view) {
    $q = trim(Request::get('q', 'string', ''));
    $grp = Request::get('grp', 'string', '');
    $grp = isset(Schema::GROUPS[$grp]) ? $grp : '';

    $presets = Presets::all();
    $order = array_flip(array_keys(Schema::GROUPS));
    uasort($presets, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));
    $hits = array_filter($presets, static function (array $p, string $k) use ($q, $grp, $adminLang): bool {
        if ('' !== $grp && ($p['group'] ?? '') !== $grp) {
            return false;
        }
        if ('' === $q) {
            return true;
        }
        $hay = $k . ' ' . $p['name'] . ' ' . Compiler::pick((array) ($p['description'] ?? []), $adminLang) . ' ' . ($p['provider'] ?? '');

        return false !== mb_stripos($hay, $q);
    }, ARRAY_FILTER_USE_BOTH);

    // search field and group filter: a plain GET form and links, no script
    $filterLinks = [new Button(Ui::raw('consent_kit_filter_all'), Url::currentBackendPage(['func' => 'add', 'q' => '' !== $q ? $q : null]),
        attributes: new HtmlAttributes(['aria-current' => '' === $grp ? 'true' : null]))];
    foreach (Schema::GROUPS as $gk => [$gname]) {
        $filterLinks[] = new Button(Ui::coreRaw($gname), Url::currentBackendPage(['func' => 'add', 'grp' => $gk, 'q' => '' !== $q ? $q : null]),
            attributes: new HtmlAttributes(['aria-current' => $gk === $grp ? 'true' : null]));
    }
    $search = '<form method="get" action="' . escape(Url::backendController()) . '">'
        . '<input type="hidden" name="page" value="consent_kit/services"><input type="hidden" name="func" value="add">'
        . ('' !== $grp ? '<input type="hidden" name="grp" value="' . escape($grp) . '">' : '')
        . Ui::field(Ui::t('consent_kit_preset_search'), (string) new Grid([
            new GridColumn(Html::raw(Ui::input('q', $q, 'ck-preset-q', ['type' => 'search', 'spellcheck' => 'false', 'autocomplete' => 'off']))),
            new GridColumn(new Button(Ui::raw('consent_kit_search'), icon: IconName::Search, hiddenLabel: true, type: 'submit'), [new GridColumnRule(Breakpoint::Xs, GridColumnWidth::Auto)]),
        ], new GridLayoutSplit(), GridGap::Small)->render(), 'ck-preset-q')
        . '</form>'
        . new ButtonGroup($filterLinks)->render()
        . '<p class="rex-u-text-muted">' . Ui::t('consent_kit_preset_results', count($hits)) . '</p>';

    $cards = [];
    if ('' === $q && '' === $grp) {
        $cards[] = new Section(
            title: Ui::raw('consent_kit_custom_service'),
            body: Html::raw('<p>' . Ui::t('consent_kit_custom_service_text') . '</p>'),
            footer: new Button(Ui::raw('consent_kit_custom_service_create'), Url::currentBackendPage(['func' => 'edit', 'id' => 0]), IconName::Add),
            headingLevel: 3,
        );
    }
    foreach ($hits as $k => $p) {
        $k = (string) $k;
        $exists = null !== $store->serviceByKey($k) || isset($codeServices[$k]);
        $n = count((array) ($p['items'] ?? []));
        $meta = Ui::badge(Ui::coreRaw((string) (Schema::GROUPS[(string) ($p['group'] ?? '')][0] ?? 'Statistik')))
            . ' <span class="rex-u-text-muted">' . (1 === $n ? Ui::t('consent_kit_entries_count_one') : Ui::t('consent_kit_entries_count', $n)) . '</span>'
            . ('own' === ($p['origin'] ?? '') ? ' ' . Ui::badge(Ui::raw('consent_kit_origin_own_preset'), BadgeVariant::Info) : '')
            . ($exists ? ' ' . Ui::badge(Ui::raw('consent_kit_preset_exists'), BadgeVariant::Success) : '');
        $cards[] = new Section(
            title: (string) $p['name'],
            body: Html::raw('<p>' . $meta . '</p><p>' . escape(Compiler::pick((array) ($p['description'] ?? []), $adminLang)) . '</p>'),
            footer: Html::raw(Ui::form($csrf, 'create_preset', '<input type="hidden" name="preset" value="' . escape($k) . '">'
                . new Button(Ui::raw('consent_kit_add_button'), icon: IconName::Add, variant: $exists ? ButtonVariant::Secondary : ButtonVariant::Primary, type: 'submit',
                    attributes: new HtmlAttributes(['aria-label' => Ui::raw('consent_kit_add_one', (string) $p['name']), 'title' => $exists ? Ui::raw('consent_kit_preset_exists_note') : null]))->render())),
            headingLevel: 3,
        );
    }

    echo new Section(
        title: Ui::raw('consent_kit_add'),
        body: Html::raw($search . ([] === $cards ? '<p>' . Ui::t('consent_kit_preset_none') . '</p>' : new Grid($cards, new GridLayoutTiles(GridTileSize::Medium))->render())
            . '<p class="rex-field-note">' . Ui::t('consent_kit_preset_disclaimer') . '</p>'),
        options: Html::raw($backButton()),
    )->render();

    return;
}

// ---------------------------------------------------------------- list

$all = Config::services();

// setup in three steps, as long as something is missing
if (Status::needsSetup()) {
    echo new Alert(Html::raw('<p><strong>' . Ui::t('consent_kit_onboarding_title') . '</strong></p><ol>'
        . '<li>' . Ui::raw('consent_kit_onboarding_1', escape(Url::backendPage('consent_kit/settings'))) . '</li>'
        . '<li>' . Ui::raw('consent_kit_onboarding_2', escape(Url::currentBackendPage(['func' => 'add']))) . '</li>'
        . '<li>' . Ui::raw('consent_kit_onboarding_3', escape(Url::backendPage('consent_kit/design'))) . '</li></ol>'), AlertType::Info)->render();
}

// status box in columns
$checks = array_map(static fn (array $c): Html => Html::raw('<p>' . Status::icon($c[0]) . $c[1] . '</p>'), Status::items());
echo Ui::section(Ui::raw('consent_kit_checklist'), (string) new Grid($checks, new GridLayoutTiles(GridTileSize::Medium))->render());

echo '<div class="rex-button-toolbar">' . new Button(Ui::raw('consent_kit_add'), Url::currentBackendPage(['func' => 'add']), IconName::Add, ButtonVariant::Primary)->render() . '</div>';

// warnings „Necessary“ over all websites
$necessary = [];
if (Consent::enabled()) {
    foreach (array_keys(Compiler::domains()) as $d) {
        try {
            $necessary += Consent::necessaryIssues(Compiler::build((string) $d));
        } catch (Throwable) {
        }
    }
}

$byGroup = [];
foreach ($all as $s) {
    $byGroup[(string) $s['grp']][] = $s;
}

$cols = ['consent_kit_col_status', 'consent_kit_col_service', 'consent_kit_entries', 'consent_kit_f_third_country_short'];
$list = '<table class="rex-table"><thead><tr>';
foreach ($cols as $c) {
    $list .= '<th scope="col">' . Ui::t($c) . '</th>';
}
$list .= '<th scope="col"><span class="rex-u-visually-hidden">' . Ui::t('consent_kit_col_actions') . '</span></th></tr></thead>';

// row actions as in the tables of the core: editing visible, the rest in the menu; buttons submit the row's form
$action = static fn (string $label, IconName $icon, array $attrs = [], ?string $url = null, bool $danger = false, ?string $confirm = null, bool $disabled = false): Action
    => new Action($label, $url, $icon, danger: $danger, confirm: $confirm, disabled: $disabled, attributes: new HtmlAttributes($attrs + (null === $url ? ['type' => 'submit'] : [])));

foreach (Schema::GROUPS as $gk => [$gname, $gdesc, $required]) {
    $list .= '<tbody><tr class="rex-u-mark"><td colspan="5"><strong>' . Ui::core($gname) . '</strong> <code>' . escape($gk) . '</code>'
        . ($required ? ' ' . Ui::badge(Ui::raw('consent_kit_required'), BadgeVariant::Neutral) . ' <small class="rex-u-text-muted">(' . Ui::t('consent_kit_always_active') . ')</small>' : '')
        . ' <small class="rex-u-text-muted">' . Ui::core($gdesc) . '</small></td></tr>';
    $rows = $byGroup[$gk] ?? [];
    if ([] === $rows) {
        $list .= '<tr><td colspan="5"><em class="rex-u-text-muted">' . Ui::t('consent_kit_group_empty') . '</em></td></tr>';
    }
    // only stored services can be moved; the neighbours are the stored services of the group
    $stored = array_values(array_filter($rows, static fn (array $s): bool => empty($s['code'])));
    $storedIds = array_column($stored, 'id');
    foreach ($rows as $s) {
        $isCode = !empty($s['code']);
        $name = (string) $s['name'];
        $complete = Compiler::isComplete($s);
        $editUrl = Status::editUrl((string) $s['skey']);
        if (!$isCode) {
            $editUrl = Url::currentBackendPage(['func' => 'edit', 'id' => (int) $s['id']]);
        }
        $hidden = '<input type="hidden" name="id" value="' . (int) ($s['id'] ?? 0) . '">';

        // status as in the structure of the core: a pill, switched by POST
        $label = $s['active'] ? Ui::raw('consent_kit_active') : Ui::raw('consent_kit_inactive');
        if ($isCode) {
            $status = (string) new StatusToggle($label, (bool) $s['active'])->render();
        } elseif (!$s['active'] && !$complete) {
            $status = new StatusToggle($label, false)->render() . '<br><small class="rex-u-text-muted">' . Ui::t('consent_kit_status_cannot') . '</small>';
        } else {
            $status = Ui::form($csrf, 'toggle', $hidden . '<button type="submit" class="rex-status" data-state="' . ($s['active'] ? 'on' : 'off') . '" aria-label="'
                . escape(Ui::raw($s['active'] ? 'consent_kit_switch_off_one' : 'consent_kit_switch_on_one', $name)) . '">' . escape($label) . '</button>');
        }

        $badges = '';
        if (!$complete) {
            $badges .= ' ' . Ui::badge(Ui::raw('consent_kit_incomplete'), BadgeVariant::Warning);
        }
        if ($isCode) {
            $badges .= ' ' . Ui::badge(Ui::raw('consent_kit_from_code'), BadgeVariant::Info)
                . (null !== $store->serviceByKey((string) $s['skey']) ? ' <small class="rex-u-text-muted">' . Ui::t('consent_kit_overrides_db') . '</small>' : '');
        }
        if (isset($necessary[(string) $s['skey']])) {
            $badges .= ' ' . Ui::badge(Ui::raw('consent_kit_necessary_warn'), BadgeVariant::Danger);
        }

        $n = count((array) $s['items']);
        $pos = array_search($s['id'] ?? null, $storedIds, true);
        if ($isCode) {
            $actions = new Actions([$action(I18n::rawMsg('view'), IconName::View, ['aria-label' => Ui::raw('consent_kit_show_one', $name)], $editUrl)])->render();
        } else {
            // one form per row: the pressed button names the action
            $actions = '<form method="post" action="' . escape(Url::currentBackendPage()) . '">' . $csrf->getHiddenField() . $hidden . new Actions(
                [$action(I18n::rawMsg('edit'), IconName::Edit, ['aria-label' => Ui::raw('consent_kit_edit_one', $name)], $editUrl)],
                menu: [
                    $action(Ui::raw('consent_kit_move_up_one', $name), IconName::Up, ['name' => 'func', 'value' => 'up'], disabled: 0 === $pos),
                    $action(Ui::raw('consent_kit_move_down_one', $name), IconName::Down, ['name' => 'func', 'value' => 'down'], disabled: $pos === count($stored) - 1),
                    $action(Ui::raw('consent_kit_delete_one', $name), IconName::Delete, ['name' => 'func', 'value' => 'delete'], danger: true, confirm: Ui::raw('consent_kit_delete_confirm', $name)),
                ],
                menuLabel: Ui::raw('consent_kit_col_actions') . ': ' . $name,
            )->render() . '</form>';
        }

        $list .= '<tr>'
            . '<td data-title="' . Ui::t('consent_kit_col_status') . '">' . $status . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_col_service') . '"><a href="' . escape($editUrl) . '"><strong>' . escape($name) . '</strong></a> <code>' . escape((string) $s['skey']) . '</code>' . $badges . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_entries') . '">' . $n . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_f_third_country_short') . '">' . ('' !== trim((string) $s['third_country']) ? escape((string) $s['third_country']) : '<span class="rex-u-text-muted">–</span>') . '</td>'
            . '<td class="rex-table-action">' . $actions . '</td>'
            . '</tr>';
    }
    $list .= '</tbody>';
}
$list .= '</table>';

echo Ui::section('', $list, table: true);
if ([] === $all) {
    echo '<p class="rex-u-text-muted">' . Ui::t('consent_kit_no_services') . '</p>';
}
