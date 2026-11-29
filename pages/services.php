<?php

/**
 * Services: list by group (active, complete, origin), switch on/off, delete, create from a preset, editor for all
 * fields, export/import as preset file ({"services": […]}) and "ask everybody again".
 */

use Klxm\ConsentKit\Backend\ServiceInput;
use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Presets;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\View\Component\BadgeVariant;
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
$report = null;

// ---------------------------------------------------------------- downloads (GET with CSRF token in the address)

if ('export' === $view) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
        $view = '';
    } else {
        $list = $id > 0 ? array_filter([$store->service($id)]) : $store->services();
        $json = (string) json_encode(['services' => array_values(array_map(Presets::fromService(...), $list))], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $name = 1 === count($list) && $id > 0 ? 'consent-service-' . reset($list)['skey'] : 'consent-services-' . date('Y-m-d');
        Response::cleanOutputBuffers();
        Response::sendResource($json, 'application/json; charset=utf-8', null, null, 'attachment', $name . '.json');
        exit;
    }
}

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

                case 'import':
                    $file = $_FILES['file']['tmp_name'] ?? '';
                    if (!is_string($file) || !is_uploaded_file($file) || (int) ($_FILES['file']['size'] ?? 0) > 2 * 1024 * 1024) {
                        echo Message::error(Ui::t('consent_kit_import_nofile'));
                        break;
                    }
                    $report = Presets::import((string) file_get_contents($file), (string) ($_FILES['file']['name'] ?? 'presets.json'), Request::post('overwrite', 'bool', false));
                    $created = [];
                    if (Request::post('create', 'bool', false)) {
                        foreach ($report['imported'] as $k) {
                            if (null === $store->serviceByKey($k) && null !== ServiceInput::fromPreset($k)) {
                                $created[] = $k;
                            }
                        }
                    }
                    $report['created'] = $created;
                    echo Message::info(Ui::t('consent_kit_import_done', count($report['imported']), count($created), count($report['skipped'])));
                    break;

                case 'reask':
                    Consent::bumpEpoch();
                    echo Message::success(Ui::t('consent_kit_reask_done'));
                    break;
            }
        } catch (Throwable $e) {
            echo Message::error(escape($e->getMessage()));
        }
    }
}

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

    echo '<p><a class="rex-button" data-size="sm" href="' . escape(Url::currentBackendPage()) . '">← ' . Ui::t('consent_kit_back_services') . '</a></p>';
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
    $adv = Ui::field(Ui::t('consent_kit_f_gcm'), $gcm, '', Ui::t('consent_kit_f_gcm_note'))
        . Ui::field(Ui::t('consent_kit_f_embed_hosts'), Ui::textarea('s[embed_hosts]', implode("\n", (array) $s['embed_hosts']), 'ck-embed', 3, ['spellcheck' => 'false', 'placeholder' => "youtube.com\nyoutube-nocookie.com"]), 'ck-embed', Ui::t('consent_kit_f_embed_hosts_note'));
    foreach (ServiceInput::CSP as $k => $dir) {
        $adv .= Ui::field(Ui::t('consent_kit_f_csp', $dir), Ui::textarea('s[csp][' . $k . ']', implode("\n", (array) ($s['csp'][$k] ?? [])), 'ck-csp-' . $k, 2, ['spellcheck' => 'false', 'placeholder' => 'https://*.example.org']), 'ck-csp-' . $k, '', $err('csp_' . $k));
    }
    $adv .= Ui::field(Ui::t('consent_kit_f_events'), Ui::textarea('s[events]', ServiceInput::json((array) $s['events']), 'ck-events', 4, ['spellcheck' => 'false', 'placeholder' => '[{"trigger": "click", "target": "a[href^=\"tel:\"]", "event": "lead"}]']), 'ck-events', Ui::t('consent_kit_f_events_note'), $err('events'))
        . Ui::field(Ui::t('consent_kit_f_variants'), Ui::textarea('s[variants]', ServiceInput::json((array) $s['variants']), 'ck-variants', 4, ['spellcheck' => 'false', 'placeholder' => '[{"domain": "", "lang": "en", "params": {"site_id": "7"}}]']), 'ck-variants', Ui::t('consent_kit_f_variants_note', implode(', ', array_keys($domains)), implode(', ', Compiler::languages())), $err('variants'))
        . Ui::field(Ui::t('consent_kit_f_param_defs'), Ui::textarea('s[param_defs]', ServiceInput::json((array) $s['param_defs']), 'ck-defs', 4, ['spellcheck' => 'false', 'placeholder' => '[{"key": "site_id", "label": {"de": "Website-ID", "en": "Site ID"}, "placeholder": "1", "pattern": "^[0-9]+$"}]']), 'ck-defs', Ui::t('consent_kit_f_param_defs_note'), $err('param_defs'));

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
            . ($sid > 0 ? ' <a class="rex-button" href="' . escape(Url::currentBackendPage(['func' => 'export', 'id' => $sid] + $csrf->getUrlParams())) . '">' . Ui::t('consent_kit_export_one') . '</a>' : '') . '</p>', ['novalidate' => true]);
        if ($sid > 0) {
            echo Ui::form($csrf, 'delete', '<input type="hidden" name="id" value="' . $sid . '">'
                . Ui::button(Ui::t('consent_kit_delete'), 'danger', ['data-size' => 'sm', 'data-confirm' => Ui::raw('consent_kit_delete_confirm', (string) $s['name'])]));
        }
    }

    return;
}

// ---------------------------------------------------------------- list

$all = Config::services();
$codeServices = Config::codeServices();
$byGroup = [];
foreach ($all as $s) {
    $byGroup[(string) $s['grp']][] = $s;
}
$list = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_f_name') . '</th><th>' . Ui::t('consent_kit_f_key') . '</th><th>' . Ui::t('consent_kit_f_group') . '</th><th>'
    . Ui::t('consent_kit_col_active') . '</th><th>' . Ui::t('consent_kit_col_complete') . '</th><th>' . Ui::t('consent_kit_origin') . '</th><th><span class="rex-u-visually-hidden">' . Ui::t('consent_kit_col_actions') . '</span></th></tr></thead>';
foreach (Schema::GROUPS as $gk => [$gname]) {
    if (empty($byGroup[$gk])) {
        continue;
    }
    $list .= '<tbody><tr><th colspan="7" scope="colgroup">' . Ui::core($gname) . '</th></tr>';
    foreach ($byGroup[$gk] as $s) {
        $isCode = !empty($s['code']);
        $complete = Compiler::isComplete($s);
        $editUrl = $isCode ? Url::currentBackendPage(['func' => 'edit', 'key' => (string) $s['skey']]) : Url::currentBackendPage(['func' => 'edit', 'id' => (int) $s['id']]);
        $actions = '';
        if ($isCode) {
            $actions = '<small>' . Ui::t('consent_kit_from_code') . (null !== $store->serviceByKey((string) $s['skey']) ? ' · ' . Ui::t('consent_kit_overrides_db') : '') . '</small>'
                . ' <a class="rex-button" data-size="sm" href="' . escape($editUrl) . '">' . Ui::t('consent_kit_show') . '</a>';
        } else {
            // one form per row: the pressed button names the action
            $actions = '<form method="post" action="' . escape(Url::currentBackendPage()) . '">' . $csrf->getHiddenField() . '<input type="hidden" name="id" value="' . (int) $s['id'] . '">'
                . '<div class="rex-button-toolbar">'
                . Ui::button($s['active'] ? Ui::t('consent_kit_switch_off') : Ui::t('consent_kit_switch_on'), '', ['name' => 'func', 'value' => 'toggle', 'data-size' => 'sm', 'aria-label' => Ui::raw($s['active'] ? 'consent_kit_switch_off_one' : 'consent_kit_switch_on_one', (string) $s['name'])])
                . '<a class="rex-button" data-size="sm" href="' . escape($editUrl) . '">' . Ui::t('consent_kit_edit') . '</a>'
                . Ui::button('✕', 'danger', ['name' => 'func', 'value' => 'delete', 'data-size' => 'sm', 'aria-label' => Ui::raw('consent_kit_delete_one', (string) $s['name']), 'data-confirm' => Ui::raw('consent_kit_delete_confirm', (string) $s['name'])])
                . '</div></form>';
        }
        $list .= '<tr>'
            . '<td data-title="' . Ui::t('consent_kit_f_name') . '"><a href="' . escape($editUrl) . '">' . escape((string) $s['name']) . '</a></td>'
            . '<td data-title="' . Ui::t('consent_kit_f_key') . '"><code>' . escape((string) $s['skey']) . '</code></td>'
            . '<td data-title="' . Ui::t('consent_kit_f_group') . '">' . Ui::core($gname) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_col_active') . '">' . Ui::badge($s['active'] ? Ui::raw('consent_kit_yes') : Ui::raw('consent_kit_no'), $s['active'] ? BadgeVariant::Success : BadgeVariant::Neutral) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_col_complete') . '">' . Ui::badge($complete ? Ui::raw('consent_kit_complete') : Ui::raw('consent_kit_incomplete'), $complete ? BadgeVariant::Success : BadgeVariant::Warning) . '</td>'
            . '<td data-title="' . Ui::t('consent_kit_origin') . '">' . escape(ServiceInput::origin($s)) . '</td>'
            . '<td class="rex-table-action">' . $actions . '</td>'
            . '</tr>';
    }
    $list .= '</tbody>';
}
$list .= '</table>';
if ([] === $all) {
    $list = '<p>' . Ui::t('consent_kit_no_services') . '</p>';
}

// presets grouped by group; existing keys are marked (a further instance gets a numbered key)
$options = [];
foreach (Presets::all() as $k => $p) {
    $g = Ui::coreRaw((string) (Schema::GROUPS[(string) ($p['group'] ?? '')][0] ?? 'Statistik'));
    $label = (string) $p['name'] . ('own' === ($p['origin'] ?? '') ? ' – ' . Ui::raw('consent_kit_origin_own_preset') : '')
        . (null !== $store->serviceByKey((string) $k) || isset($codeServices[$k]) ? ' – ' . Ui::raw('consent_kit_preset_exists') : '');
    $options[$g][(string) $k] = $label;
}
$order = array_map(static fn (array $g): string => Ui::coreRaw($g[0]), array_values(Schema::GROUPS));
uksort($options, static fn (string $a, string $b): int => (array_search($a, $order, true) ?: 0) <=> (array_search($b, $order, true) ?: 0));
foreach ($options as &$opts) {
    asort($opts, SORT_NATURAL | SORT_FLAG_CASE);
}
unset($opts);
$add = Ui::form($csrf, 'create_preset', Ui::field(Ui::t('consent_kit_preset'), Ui::select('preset', $options, '', 'ck-preset', ['required' => true]), 'ck-preset', Ui::t('consent_kit_preset_note_add', count(Presets::all())))
    . '<p>' . Ui::button(Ui::t('consent_kit_preset_create'), 'primary') . ' <a class="rex-button" href="' . escape(Url::currentBackendPage(['func' => 'edit', 'id' => 0])) . '">' . Ui::t('consent_kit_service_new') . '</a></p>');

$io = '<p><a class="rex-button" href="' . escape(Url::currentBackendPage(['func' => 'export'] + $csrf->getUrlParams())) . '">' . Ui::t('consent_kit_export') . '</a></p>'
    . '<p class="rex-field-note">' . Ui::t('consent_kit_export_note') . '</p>'
    . Ui::form($csrf, 'import', Ui::field(Ui::t('consent_kit_import_file'), '<input type="file" id="ck-import" name="file" accept=".json,application/json" required>', 'ck-import', Ui::t('consent_kit_import_note'))
        . Ui::check('create', true, Ui::t('consent_kit_import_create')) . Ui::check('overwrite', false, Ui::t('consent_kit_import_overwrite'))
        . '<p>' . Ui::button(Ui::t('consent_kit_import')) . '</p>', ['enctype' => 'multipart/form-data']);
if (null !== $report) {
    $io .= '<p>' . Ui::t('consent_kit_import_file_saved', (string) $report['file']) . '</p>';
    if ([] !== $report['skipped']) {
        $io .= '<ul>' . implode('', array_map(static fn (string $x): string => '<li>' . escape($x) . '</li>', $report['skipped'])) . '</ul>';
    }
}
$own = Presets::ownFiles();
if ([] !== $own) {
    $io .= '<p>' . Ui::t('consent_kit_own_presets') . '</p><ul>' . implode('', array_map(static fn (array $f): string => '<li><code>' . escape($f['file']) . '</code> – ' . escape(implode(', ', $f['keys'])) . '</li>', $own)) . '</ul>';
}

$reask = '<p>' . Ui::t('consent_kit_reask_note', Consent::epoch()) . '</p>'
    . Ui::form($csrf, 'reask', Ui::button(Ui::t('consent_kit_reask'), 'warning', ['data-confirm' => Ui::raw('consent_kit_reask_confirm')]));

echo Ui::section(Ui::raw('consent_kit_services_title', count($all)), $list, table: [] !== $all);
echo Ui::section(Ui::raw('consent_kit_add'), $add);
echo Ui::section(Ui::raw('consent_kit_io'), $io, true, null === $report);
echo Ui::section(Ui::raw('consent_kit_reask'), $reask, true, true);
