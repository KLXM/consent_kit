<?php

/**
 * Tools of the shared core: cookie scanner (consent-scan.mjs → API function consent_kit_scan → Http::scan), Open Cookie
 * Database (state, download on request, search), imports (consent_manager tables, exports as JSON), services as preset
 * file (export/import), „ask everybody again“ and the overview of `consent:status`. Everything that changes data is a POST
 * form with CSRF token; imported or created services always start inactive.
 */

use Klxm\ConsentKit\Api\ScanApi;
use Klxm\ConsentKit\Backend\ServiceInput;
use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKit\Backend\Tools;
use Klxm\ConsentKitBase\CodeGuard;
use Klxm\ConsentKitBase\Catalog;
use Klxm\ConsentKitBase\Config;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Import\ConsentManager;
use Klxm\ConsentKitBase\Import\Json;
use Klxm\ConsentKitBase\Import\Services;
use Klxm\ConsentKitBase\Ports;
use Klxm\ConsentKitBase\Presets;
use Klxm\ConsentKitBase\Scanner;
use Klxm\ConsentKitBase\Schema;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\View\Component\Button;
use Redaxo\Core\View\Component\IconName;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_tools');
$store = Ports::store();
$func = Request::post('func', 'string', '');
$presetReport = null; // report of a preset file import

// ---------------------------------------------------------------- export as preset file (GET with CSRF token in the address)

if ('export' === Request::get('func', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } else {
        $id = Request::get('id', 'int', 0);
        $services = $id > 0 ? array_filter([$store->service($id)]) : $store->services();
        $json = (string) json_encode(['services' => array_values(array_map(Presets::fromService(...), $services))], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $name = 1 === count($services) && $id > 0 ? 'consent-service-' . reset($services)['skey'] : 'consent-services-' . date('Y-m-d');
        Response::cleanOutputBuffers();
        Response::sendResource($json, 'application/json; charset=utf-8', null, null, 'attachment', $name . '.json');
        exit;
    }
}
$scanReport = null;   // Scanner::report() of the names posted by tools.mjs
$foundJson = '';
$importReport = null; // report of an import check, with the form to confirm it
$importConfirm = '';

$editLink = static fn (string $key): string => null !== ($s = $store->serviceByKey($key))
    ? ' <a href="' . escape(Url::backendPage('consent_kit/services', ['func' => 'edit', 'id' => (int) $s['id']])) . '">' . Ui::t('consent_kit_edit') . '</a>' : '';
$list = static fn (array $items): string => [] === $items ? '' : '<ul>' . implode('', array_map(static fn ($x): string => '<li>' . escape((string) $x) . '</li>', $items)) . '</ul>';
$group = static fn (string $g): string => Ui::coreRaw((string) (Schema::GROUPS[$g][0] ?? $g));
/** Report of an importer: imported, skipped, notes, domains */
$reportHtml = static function (array $r) use ($list): string {
    $html = '<p>' . Ui::t('consent_kit_tools_report', count($r['imported']), count($r['skipped'])) . '</p>';
    if ([] !== $r['imported']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_report_imported') . '</h3>' . $list($r['imported']);
    }
    if ([] !== $r['skipped']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_report_skipped') . '</h3>' . $list($r['skipped']);
    }
    if ([] !== $r['notes']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_report_notes') . '</h3>' . $list($r['notes']);
    }
    if ([] !== ($r['domains'] ?? [])) {
        $html .= '<p>' . Ui::t('consent_kit_tools_report_domains', implode(', ', $r['domains'])) . '</p>';
    }
    if ([] !== ($r['texts'] ?? [])) {
        $html .= '<p>' . Ui::t('consent_kit_tools_report_texts', implode(', ', array_keys($r['texts']))) . '</p>';
    }

    return $html;
};
/** Save the services of an import, optionally merge its texts into the settings (own texts of the website win) */
$saveImport = static function (array $r, bool $texts) use ($store, $list): void {
    $res = Services::save($r['services']);
    $msg = Ui::t('consent_kit_tools_import_saved', count($res['saved'])) . $list($res['skipped']);
    if ($texts && [] !== $r['texts']) {
        $settings = $store->settings();
        foreach ($r['texts'] as $lang => $t) {
            $settings['texts'][$lang] = (array) ($settings['texts'][$lang] ?? []) + (array) $t;
        }
        $store->saveSettings($settings);
        $msg .= '<br>' . Ui::t('consent_kit_tools_import_texts_saved') . (array_key_exists('texts', Config::fixedSettings()) ? ' ' . Ui::t('consent_kit_tools_texts_fixed') : '');
    }
    echo Message::success($msg);
};

// ---------------------------------------------------------------- actions (POST)

if ('' !== $func) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
        $func = '';
    }
}

try {
    switch ($func) {
        // ---------- scanner: suggestions are always computed again from the names (never taken from the browser)
        case 'scan_suggest':
        case 'scan_preset':
        case 'scan_own':
        case 'scan_items':
            $foundJson = Request::post('found', 'string', '');
            $found = Tools::found($foundJson);
            $scanReport = Scanner::report($found['entries'], $found['hosts']);
            $sug = $scanReport['suggestions'];
            $key = Request::post('key', 'string', '');
            if ('scan_preset' === $func) {
                $newId = in_array($key, array_column($sug['new_services'], 'preset'), true) ? ServiceInput::fromPreset($key) : null;
                echo null === $newId ? Message::error(Ui::t('consent_kit_preset_missing'))
                    : Message::success(Ui::t('consent_kit_tools_scan_created', (string) $store->service($newId)['name']) . ' <a href="' . escape(Url::backendPage('consent_kit/services', ['func' => 'edit', 'id' => $newId])) . '">' . Ui::t('consent_kit_edit') . '</a>');
            } elseif ('scan_own' === $func) {
                $n = array_find($sug['new_services'], static fn (array $x): bool => null === $x['preset'] && $x['name'] === $key);
                if (null === $n || [] === $n['items']) {
                    echo Message::error(Ui::t('consent_kit_tools_scan_gone'));
                } else {
                    $base = Services::key($n['name']) ?: 'service';
                    $skey = $base;
                    for ($i = 2; null !== $store->serviceByKey($skey) || isset(Config::codeServices()[$skey]); ++$i) {
                        $skey = substr($base, 0, 56) . '_' . $i;
                    }
                    $svc = Services::blank($skey, isset(Schema::GROUPS[$n['group']]) ? $n['group'] : 'functional', $n['name']);
                    $svc['preset'] = '';
                    $svc['items'] = $n['items'];
                    $newId = $store->saveService(0, ['active' => false] + $svc);
                    echo Message::success(Ui::t('consent_kit_tools_scan_created', $n['name']) . ' <a href="' . escape(Url::backendPage('consent_kit/services', ['func' => 'edit', 'id' => $newId])) . '">' . Ui::t('consent_kit_edit') . '</a>');
                }
            } elseif ('scan_items' === $func) {
                $m = array_find($sug['missing_items'], static fn (array $x): bool => $x['service'] === $key);
                $s = $store->serviceByKey($key);
                if (null === $m || null === $s) {
                    echo Message::error(null === $s && null !== $m ? Ui::t('consent_kit_tools_scan_code_service', $m['name']) : Ui::t('consent_kit_tools_scan_gone'));
                } else {
                    $items = array_values((array) $s['items']);
                    $have = array_map(static fn (array $i): string => ($i['type'] ?? 'cookie') . ':' . ($i['name'] ?? ''), $items);
                    $added = [];
                    foreach ($m['items'] as $it) {
                        if (!in_array($it['type'] . ':' . $it['name'], $have, true)) {
                            $items[] = $it;
                            $added[] = $it['name'];
                        }
                    }
                    $store->saveService((int) $s['id'], ['items' => $items]);
                    echo Message::success(Ui::t('consent_kit_tools_scan_items_added', count($added), (string) $s['name']) . $editLink($key));
                }
            }
            if ('scan_suggest' !== $func) {
                // services changed: match once more, so the list shows what is still open
                Consent::flush();
                $scanReport = Scanner::report($found['entries'], $found['hosts']);
            }
            break;

            // ---------- Open Cookie Database
        case 'catalog_update':
            $rows = Tools::updateCatalog();
            Catalog::useFile(Tools::catalogFile());
            echo Message::success(Ui::t('consent_kit_tools_catalog_updated', $rows));
            break;

            // ---------- import from consent_manager (tables are read again on confirmation)
        case 'cm_check':
        case 'cm_save':
            if (!Tools::hasConsentManager()) {
                echo Message::error(Ui::t('consent_kit_tools_cm_missing'));
                break;
            }
            $r = ConsentManager::fromArray(Tools::consentManagerRows(), Tools::clangCodes());
            if ('cm_save' === $func) {
                $saveImport($r, Request::post('texts', 'bool', false));
            } else {
                $importReport = $r;
                $importConfirm = 'cm_save';
            }
            break;

            // ---------- import of an export (the file travels to the confirmation as a signed hidden field)
        case 'json_check':
            $file = $_FILES['file']['tmp_name'] ?? '';
            if (!is_string($file) || !is_uploaded_file($file) || (int) ($_FILES['file']['size'] ?? 0) > 2 * 1024 * 1024) {
                echo Message::error(Ui::t('consent_kit_import_nofile'));
                break;
            }
            $raw = (string) file_get_contents($file);
            $importReport = Json::fromString($raw, Tools::clangCodes());
            $importConfirm = 'json_save';
            break;

            // ---------- preset file: stored as own preset, missing services created on request (inactive)
        case 'preset_import':
            $file = $_FILES['file']['tmp_name'] ?? '';
            if (!is_string($file) || !is_uploaded_file($file) || (int) ($_FILES['file']['size'] ?? 0) > 2 * 1024 * 1024) {
                echo Message::error(Ui::t('consent_kit_import_nofile'));
                break;
            }
            $presetReport = Presets::import((string) file_get_contents($file), (string) ($_FILES['file']['name'] ?? 'presets.json'), Request::post('overwrite', 'bool', false));
            $created = [];
            if (Request::post('create', 'bool', false)) {
                foreach ($presetReport['imported'] as $k) {
                    if (null === $store->serviceByKey($k) && null !== ServiceInput::fromPreset($k)) {
                        $created[] = $k;
                    }
                }
            }
            echo Message::info(Ui::t('consent_kit_import_done', count($presetReport['imported']), count($created), count($presetReport['skipped'])));
            break;

            // ---------- ask everybody again
        case 'reask':
            Consent::bumpEpoch();
            echo Message::success(Ui::t('consent_kit_reask_done'));
            break;

        case 'json_save':
            $raw = Tools::verify(Request::post('data', 'string', ''), Request::post('data_sig', 'string', ''));
            if (null === $raw) {
                echo Message::error(Ui::t('consent_kit_tools_import_tampered'));
                break;
            }
            $saveImport(Json::fromString($raw, Tools::clangCodes()), Request::post('texts', 'bool', false));
            break;
    }
} catch (Throwable $e) {
    echo Message::error(escape($e->getMessage()));
}

// ---------------------------------------------------------------- scanner

$start = Url::article(Article::getSiteStartArticleId());
$scanner = '<p>' . Ui::t('consent_kit_tools_scan_note') . '</p>'
    . '<div' . Ui::attrs([
        'data-consent-scan' => Url::backendController(ScanApi::getUrlParams()),
        'data-labels' => (string) json_encode(Scanner::labels(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'data-suggest-form' => 'ck-scan-suggest',
    ]) . '>'
    . Ui::field(Ui::t('consent_kit_tools_scan_url'), Ui::input('scan_url', $start, 'ck-scan-url', ['data-consent-scan-url' => true, 'spellcheck' => 'false', 'autocomplete' => 'off']), 'ck-scan-url', Ui::t('consent_kit_tools_scan_url_note'))
    . '<p><button type="button" class="rex-button" data-variant="primary" data-consent-scan-start>' . Ui::core('Seite prüfen') . '</button></p>'
    . '<div data-consent-scan-result aria-live="polite"></div>'
    . '</div>'
    . Ui::form($csrf, 'scan_suggest', '<input type="hidden" name="found" value="">'
        . '<p>' . Ui::button(Ui::t('consent_kit_tools_scan_suggest')) . '</p>', ['id' => 'ck-scan-suggest', 'hidden' => true]);

echo Ui::section(Ui::raw('consent_kit_tools_scan'), $scanner);

if (null !== $scanReport) {
    $sug = $scanReport['suggestions'];
    $hidden = '<input type="hidden" name="found" value="' . escape($foundJson) . '">';
    $html = '<p>' . Ui::t('consent_kit_tools_scan_summary', count($scanReport['entries']), count($scanReport['hosts'])) . '</p>';
    if ([] !== $sug['new_services']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_scan_new') . '</h3><table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_f_name') . '</th><th>' . Ui::t('consent_kit_f_group') . '</th><th>'
            . Ui::t('consent_kit_tools_scan_found') . '</th><th><span class="rex-u-visually-hidden">' . Ui::t('consent_kit_col_actions') . '</span></th></tr></thead><tbody>';
        foreach ($sug['new_services'] as $n) {
            $own = null === $n['preset'];
            $action = $own && [] === $n['items'] ? '' : Ui::form($csrf, $own ? 'scan_own' : 'scan_preset', $hidden . '<input type="hidden" name="key" value="' . escape($own ? $n['name'] : (string) $n['preset']) . '">'
                . Ui::button($own ? Ui::t('consent_kit_tools_scan_create_own') : Ui::t('consent_kit_tools_scan_create'), '', ['data-size' => 'sm', 'aria-label' => Ui::raw($own ? 'consent_kit_tools_scan_create_own_one' : 'consent_kit_tools_scan_create_one', $n['name'])]));
            $html .= '<tr><td data-title="' . Ui::t('consent_kit_f_name') . '">' . escape($n['name']) . ($own ? '<br><small>' . Ui::core('Eigener Dienst (Angaben aus der Open Cookie Database)') . '</small>' : '') . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_f_group') . '">' . escape($group($n['group'])) . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_tools_scan_found') . '"><code>' . escape(implode(', ', array_merge($n['entries'], $n['hosts']))) . '</code></td>'
                . '<td class="rex-table-action">' . $action . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }
    if ([] !== $sug['missing_items']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_scan_missing') . '</h3><table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_page_services') . '</th><th>'
            . Ui::t('consent_kit_items') . '</th><th><span class="rex-u-visually-hidden">' . Ui::t('consent_kit_col_actions') . '</span></th></tr></thead><tbody>';
        foreach ($sug['missing_items'] as $m) {
            $html .= '<tr><td data-title="' . Ui::t('consent_kit_page_services') . '">' . escape($m['name']) . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_items') . '"><code>' . escape(implode(', ', array_column($m['items'], 'name'))) . '</code></td>'
                . '<td class="rex-table-action">' . Ui::form($csrf, 'scan_items', $hidden . '<input type="hidden" name="key" value="' . escape($m['service']) . '">'
                    . Ui::button(Ui::t('consent_kit_tools_scan_add_items'), '', ['data-size' => 'sm', 'aria-label' => Ui::raw('consent_kit_tools_scan_add_items_one', $m['name'])])) . '</td></tr>';
        }
        $html .= '</tbody></table>';
    }
    if ([] !== $sug['inactive']) {
        $html .= '<h3>' . Ui::t('consent_kit_tools_scan_inactive') . '</h3>' . $list(array_map(static fn (array $x): string => $x['name'] . ': ' . ($x['entry'] ?? $x['host'] ?? ''), $sug['inactive']));
    }
    if ([] === $sug['new_services'] && [] === $sug['missing_items'] && [] === $sug['inactive']) {
        $html .= Message::info(Ui::t('consent_kit_tools_scan_nothing'));
    }
    $html .= '<p class="rex-field-note">' . Ui::t('consent_kit_tools_scan_inactive_note') . '</p>';
    echo Ui::section(Ui::raw('consent_kit_tools_scan_suggestions'), $html);
}

// ---------------------------------------------------------------- Open Cookie Database

$meta = Catalog::meta();
$own = Catalog::file() === Tools::catalogFile();
$q = Request::get('q', 'string', '');
$ocd = '<p>' . Ui::t('consent_kit_tools_catalog_note') . '</p>'
    . '<dl class="rex-u-dl-horizontal">'
    . '<dt>' . Ui::t('consent_kit_tools_catalog_rows') . '</dt><dd>' . Catalog::count() . '</dd>'
    . '<dt>' . Ui::t('consent_kit_tools_catalog_date') . '</dt><dd>' . escape((string) ($meta['fetched'] ?? $meta['date'] ?? '–')) . '</dd>'
    . '<dt>' . Ui::t('consent_kit_tools_catalog_file') . '</dt><dd>' . ($own ? Ui::t('consent_kit_tools_catalog_own') : Ui::t('consent_kit_tools_catalog_bundled')) . '</dd>'
    . '<dt>' . Ui::t('consent_kit_tools_catalog_source') . '</dt><dd><a href="' . escape(Catalog::REPOSITORY) . '" target="_blank" rel="noopener noreferrer">' . escape(Catalog::REPOSITORY) . '</a> (' . escape(Catalog::LICENSE) . ')</dd>'
    . '</dl>'
    . Ui::form($csrf, 'catalog_update', '<p>' . Ui::button(Ui::t('consent_kit_tools_catalog_update')) . '</p>')
    . '<form method="get" action="' . escape(Url::backendController()) . '"><input type="hidden" name="page" value="consent_kit/tools">'
    . Ui::field(Ui::t('consent_kit_tools_catalog_search'), Ui::input('q', $q, 'ck-ocd-q', ['type' => 'search', 'spellcheck' => 'false', 'placeholder' => '_ga*']), 'ck-ocd-q', Ui::t('consent_kit_tools_catalog_search_note'))
    . '<p>' . Ui::button(Ui::t('consent_kit_tools_catalog_search_go')) . '</p></form>';
if ('' !== trim($q)) {
    $hits = Catalog::search($q, 50);
    if ([] === $hits) {
        $ocd .= '<p>' . Ui::t('consent_kit_tools_catalog_none') . '</p>';
    } else {
        $ocd .= '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_i_name') . '</th><th>' . Ui::t('consent_kit_tools_catalog_platform') . '</th><th>' . Ui::t('consent_kit_f_group') . '</th><th>'
            . Ui::t('consent_kit_i_duration') . '</th><th>' . Ui::t('consent_kit_preset') . '</th><th>' . Ui::t('consent_kit_tools_catalog_description') . '</th></tr></thead><tbody>';
        foreach ($hits as $h) {
            $privacy = '' !== $h['privacy_url'] ? '<br><a href="' . escape($h['privacy_url']) . '" target="_blank" rel="noopener noreferrer">' . Ui::t('consent_kit_tools_catalog_privacy') . '</a>' : '';
            $ocd .= '<tr><td data-title="' . Ui::t('consent_kit_i_name') . '"><code>' . escape($h['pattern']) . '</code></td>'
                . '<td data-title="' . Ui::t('consent_kit_tools_catalog_platform') . '">' . escape($h['platform']) . ('' !== $h['controller'] ? '<br><small>' . escape($h['controller']) . '</small>' : '') . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_f_group') . '">' . escape($group($h['group'])) . '<br><small>' . escape($h['category']) . '</small></td>'
                . '<td data-title="' . Ui::t('consent_kit_i_duration') . '">' . escape($h['retention']) . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_preset') . '">' . (null !== $h['preset'] ? '<code>' . escape($h['preset']) . '</code>' : '–') . '</td>'
                . '<td data-title="' . Ui::t('consent_kit_tools_catalog_description') . '">' . escape($h['description']) . $privacy . '</td></tr>';
        }
        $ocd .= '</tbody></table>';
        if (count($hits) >= 50) {
            $ocd .= '<p class="rex-field-note">' . Ui::t('consent_kit_tools_catalog_more') . '</p>';
        }
    }
}
echo Ui::section(Ui::raw('consent_kit_tools_catalog'), $ocd, true, '' === trim($q) && 'catalog_update' !== $func);

// ---------------------------------------------------------------- import

$import = '';
if (null !== $importReport) {
    $confirm = $reportHtml($importReport);
    if ([] !== $importReport['services'] || [] !== $importReport['texts']) {
        $inner = ('json_save' === $importConfirm ? Tools::signedField('data', (string) $raw) : '')
            . ([] !== $importReport['texts'] ? Ui::check('texts', true, Ui::t('consent_kit_tools_import_texts')) : '')
            . '<p>' . Ui::button(Ui::t('consent_kit_tools_import_confirm', count($importReport['services'])), 'primary') . '</p>';
        $confirm .= Ui::form($csrf, $importConfirm, $inner);
    }
    echo Ui::section(Ui::raw('consent_kit_tools_import_check'), $confirm);
}
if (Tools::hasConsentManager()) {
    $import .= '<h3>' . Ui::t('consent_kit_tools_cm') . '</h3><p>' . Ui::t('consent_kit_tools_cm_note') . '</p>'
        . Ui::form($csrf, 'cm_check', '<p>' . Ui::button(Ui::t('consent_kit_tools_cm_check')) . '</p>');
}
$import .= '<h3>' . Ui::t('consent_kit_tools_json') . '</h3>'
    . Ui::form($csrf, 'json_check', Ui::field(Ui::t('consent_kit_tools_json_file'), '<input type="file" id="ck-tools-json" name="file" accept=".json,application/json" required>', 'ck-tools-json', Ui::t('consent_kit_tools_json_note'))
        . '<p>' . Ui::button(Ui::t('consent_kit_tools_json_check')) . '</p>', ['enctype' => 'multipart/form-data']);
$import .= '<p class="rex-field-note">' . Ui::t('consent_kit_tools_import_note') . '</p>'
    . (CodeGuard::allowed() ? '' : '<p class="rex-field-note">' . Ui::t('consent_kit_code_locked_import') . '</p>');
echo Ui::section(Ui::raw('consent_kit_tools_import'), $import, true, null === $importReport && !in_array($func, ['cm_save', 'json_save'], true));

// ---------------------------------------------------------------- services as preset file

$io = '<p>' . new Button(Ui::raw('consent_kit_export'), Url::currentBackendPage(['func' => 'export'] + $csrf->getUrlParams()), IconName::Download)->render() . '</p>'
    . '<p class="rex-field-note">' . Ui::t('consent_kit_export_note') . '</p>'
    . (!CodeGuard::allowed() ? '<p class="rex-field-note">' . Ui::t('consent_kit_code_locked_presets') . '</p>' : Ui::form($csrf, 'preset_import', Ui::field(Ui::t('consent_kit_import_file'), '<input type="file" id="ck-import" name="file" accept=".json,application/json" required>', 'ck-import', Ui::t('consent_kit_import_note'))
        . Ui::check('create', true, Ui::t('consent_kit_import_create')) . Ui::check('overwrite', false, Ui::t('consent_kit_import_overwrite'))
        . '<p>' . Ui::button(Ui::t('consent_kit_import')) . '</p>', ['enctype' => 'multipart/form-data']));
if (null !== $presetReport) {
    $io .= '<p>' . Ui::t('consent_kit_import_file_saved', (string) $presetReport['file']) . '</p>' . $list($presetReport['skipped']);
}
$ownPresets = Presets::ownFiles();
if ([] !== $ownPresets) {
    $io .= '<p>' . Ui::t('consent_kit_own_presets') . '</p><ul>' . implode('', array_map(static fn (array $f): string => '<li><code>' . escape($f['file']) . '</code> – ' . escape(implode(', ', $f['keys'])) . '</li>', $ownPresets)) . '</ul>';
}
echo Ui::section(Ui::raw('consent_kit_io'), $io, true, null === $presetReport);

// ---------------------------------------------------------------- ask everybody again

echo Ui::section(Ui::raw('consent_kit_reask'), '<p>' . Ui::t('consent_kit_reask_note', Consent::epoch()) . '</p>'
    . Ui::form($csrf, 'reask', Ui::button(Ui::t('consent_kit_reask'), 'warning', ['data-confirm' => Ui::raw('consent_kit_reask_confirm')])), true, 'reask' !== $func);

// ---------------------------------------------------------------- overview as on the console

echo Ui::section(Ui::raw('consent_kit_status_lines'), '<pre><code>' . escape(implode("\n", Consent::statusLines())) . '</code></pre>'
    . '<p class="rex-field-note">' . Ui::t('consent_kit_status_cli') . '</p>', true, true);
