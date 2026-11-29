<?php

/**
 * Proof log: figures (30 days, per consent id only the latest decision), filter, table with paging, CSV download,
 * snapshot of a revision (what was offered and shown), purge by retention.
 */

use Klxm\ConsentKit\Backend\Ui;
use Klxm\ConsentKitBase\Compiler;
use Klxm\ConsentKitBase\Consent;
use Klxm\ConsentKitBase\Log;
use Klxm\ConsentKitBase\Ports;
use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Base\UrlProviderInterface;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Util\Pager;
use Redaxo\Core\View\Component\Pagination;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('consent_kit_log');
$domains = Compiler::domains();
$filters = [
    'id' => mb_substr(trim(Request::get('id', 'string', '')), 0, 40),
    'action' => Request::get('action', 'string', ''),
    'from' => Request::get('from', 'string', ''),
    'to' => Request::get('to', 'string', ''),
    'domain' => Request::get('domain', 'string', ''),
];
$active = array_filter(Log::filter($filters), static fn (mixed $v): bool => '' !== $v);

// ---------------------------------------------------------------- CSV (GET with CSRF token)

if ('csv' === Request::get('func', 'string', '')) {
    if ($csrf->isValid()) {
        Response::cleanOutputBuffers();
        Response::sendResource(Log::csv($active), 'text/csv; charset=utf-8', null, null, 'attachment', 'consent-log-' . date('Y-m-d') . '.csv');
        exit;
    }
    echo Message::error(Ui::t('consent_kit_csrf'));
}

if ('purge' === Request::post('func', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(Ui::t('consent_kit_csrf'));
    } else {
        echo Message::success(Ui::t('consent_kit_log_purged', Log::purge()));
    }
}

// ---------------------------------------------------------------- revision (snapshot)

$revId = Request::get('revision', 'int', 0);
if ($revId > 0) {
    $rev = Ports::store()->findRevision($revId);
    echo '<p><a class="rex-button" data-size="sm" href="' . escape(Url::currentBackendPage()) . '">← ' . Ui::t('consent_kit_back_log') . '</a></p>';
    if (null === $rev) {
        echo Message::error(Ui::t('consent_kit_revision_missing'));

        return;
    }
    $snap = (array) $rev['snapshot'];
    $body = '<p>' . Ui::t('consent_kit_revision_meta', (string) $rev['created_at'], (string) ($domains[$rev['host']] ?? $rev['host']), (string) ($snap['lang'] ?? ''), (int) ($snap['epoch'] ?? 0)) . '</p>';
    foreach ((array) ($snap['groups'] ?? []) as $g) {
        $body .= '<h3>' . escape((string) ($g['name'] ?? '')) . (!empty($g['required']) ? ' · ' . Ui::t('consent_kit_always_active') : '') . '</h3>';
        foreach ((array) ($g['services'] ?? []) as $s) {
            $body .= '<p><strong>' . escape((string) ($s['name'] ?? '')) . '</strong> <code>' . escape((string) ($s['key'] ?? '')) . '</code>'
                . ('' !== (string) ($s['h'] ?? '') ? ' · ' . Ui::t('consent_kit_fingerprint') . ' <code>' . escape((string) $s['h']) . '</code>' : '') . '</p>';
            $meta = array_filter([
                Ui::raw('consent_kit_f_provider') => (string) ($s['provider'] ?? ''),
                Ui::raw('consent_kit_f_privacy_url') => (string) ($s['privacyUrl'] ?? ''),
                Ui::raw('consent_kit_f_third_country') => (string) ($s['thirdCountry'] ?? ''),
                Ui::raw('consent_kit_description') => is_string($s['description'] ?? null) ? $s['description'] : '',
            ], static fn (string $x): bool => '' !== $x);
            if ([] !== $meta) {
                $body .= '<dl class="rex-u-dl-horizontal">';
                foreach ($meta as $k => $x) {
                    $body .= '<dt>' . escape($k) . '</dt><dd>' . escape($x) . '</dd>';
                }
                $body .= '</dl>';
            }
            if (!empty($s['items'])) {
                $body .= '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_i_name') . '</th><th>' . Ui::t('consent_kit_i_type') . '</th><th>' . Ui::t('consent_kit_i_host') . '</th><th>'
                    . Ui::t('consent_kit_i_duration') . '</th><th>' . Ui::t('consent_kit_i_purpose') . '</th></tr></thead><tbody>';
                foreach ((array) $s['items'] as $i) {
                    $body .= '<tr><td><code>' . escape((string) ($i['name'] ?? '')) . '</code></td><td>' . escape((string) ($i['typeLabel'] ?? $i['type'] ?? '')) . '</td><td>'
                        . escape((string) (($i['host'] ?? '') ?: Ui::raw('consent_kit_own_domain'))) . '</td><td>' . escape((string) ($i['duration'] ?? '')) . '</td><td>' . escape((string) ($i['purpose'] ?? '')) . '</td></tr>';
                }
                $body .= '</tbody></table>';
            }
        }
    }
    echo Ui::section(Ui::raw('consent_kit_revision', $revId), $body);

    // what the visitor saw: texts, first-layer summary, presentation (DSK OH Digitale Dienste Rn. 85)
    $shown = (array) ($snap['shown'] ?? []);
    if ([] !== $shown) {
        $rows = '';
        foreach ((array) ($shown['texts'] ?? []) as $k => $t) {
            $rows .= '<tr><th scope="row"><code>' . escape((string) $k) . '</code></th><td>' . escape((string) $t) . '</td></tr>';
        }
        if ('' !== (string) ($shown['summary'] ?? '')) {
            $rows .= '<tr><th scope="row">' . Ui::t('consent_kit_summary') . '</th><td>' . escape((string) $shown['summary']) . '</td></tr>';
        }
        foreach ((array) ($shown['layout'] ?? []) as $k => $x) {
            $rows .= '<tr><th scope="row"><code>' . escape((string) $k) . '</code></th><td>' . escape(is_bool($x) ? ($x ? 'true' : 'false') : (is_scalar($x) ? (string) $x : (string) json_encode($x))) . '</td></tr>';
        }
        echo Ui::section(Ui::raw('consent_kit_shown'), '<table class="rex-table"><tbody>' . $rows . '</tbody></table>', true, table: true);
    }

    return;
}

// ---------------------------------------------------------------- figures

$stats = Log::stats(30);
$figures = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_log_decision') . '</th><th class="rex-table-number">' . Ui::t('consent_kit_log_count') . '</th><th class="rex-table-number">' . Ui::t('consent_kit_log_share') . '</th></tr></thead><tbody>';
$figures .= '<tr><th scope="row">' . Ui::t('consent_kit_log_total') . '</th><td class="rex-table-number">' . (int) $stats['total'] . '</td><td></td></tr>';
foreach ($stats['actions'] as $a => $n) {
    $pct = $stats['total'] ? round($n * 100 / $stats['total']) : 0;
    $figures .= '<tr><td>' . Ui::core(Log::ACTIONS[$a] ?? (string) $a) . '</td><td class="rex-table-number">' . (int) $n . '</td><td class="rex-table-number">' . (int) $pct . ' %</td></tr>';
}
$figures .= '</tbody></table>';
if ([] !== $stats['services']) {
    $figures .= '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_log_service') . '</th><th class="rex-table-number">' . Ui::t('consent_kit_log_accepted_by') . '</th><th class="rex-table-number">' . Ui::t('consent_kit_log_share') . '</th></tr></thead><tbody>';
    foreach ($stats['services'] as $k => $n) {
        $pct = $stats['total'] ? round($n * 100 / $stats['total']) : 0;
        $figures .= '<tr><td><code>' . escape((string) $k) . '</code></td><td class="rex-table-number">' . (int) $n . '</td><td class="rex-table-number">' . (int) $pct . ' %</td></tr>';
    }
    $figures .= '</tbody></table>';
}

// ---------------------------------------------------------------- filter

$actions = ['' => Ui::raw('consent_kit_all')];
foreach (Log::ACTIONS as $k => $l) {
    $actions[$k] = Ui::coreRaw($l);
}
$filter = '<form method="get" action="' . escape(Url::currentBackendPage()) . '">'
    . '<input type="hidden" name="page" value="' . escape(Controller::getCurrentPage()) . '">'
    . Ui::field(Ui::t('consent_kit_log_id'), Ui::input('id', $filters['id'], 'ck-lf-id', ['spellcheck' => 'false', 'autocomplete' => 'off']), 'ck-lf-id')
    . Ui::field(Ui::t('consent_kit_log_decision'), Ui::select('action', $actions, $filters['action'], 'ck-lf-action'), 'ck-lf-action')
    . Ui::field(Ui::t('consent_kit_log_from'), Ui::input('from', $filters['from'], 'ck-lf-from', ['type' => 'date']), 'ck-lf-from')
    . Ui::field(Ui::t('consent_kit_log_to'), Ui::input('to', $filters['to'], 'ck-lf-to', ['type' => 'date']), 'ck-lf-to')
    . (count($domains) > 1 ? Ui::field(Ui::t('consent_kit_log_domain'), Ui::select('domain', ['' => Ui::raw('consent_kit_all')] + array_map('strval', $domains), $filters['domain'], 'ck-lf-domain'), 'ck-lf-domain') : '')
    . '<p>' . Ui::button(Ui::t('consent_kit_log_filter'), 'primary')
    . ' <a class="rex-button" href="' . escape(Url::currentBackendPage()) . '">' . Ui::t('consent_kit_log_reset') . '</a>'
    . ' <a class="rex-button" href="' . escape(Url::currentBackendPage(['func' => 'csv'] + $active + $csrf->getUrlParams())) . '">' . Ui::t('consent_kit_log_csv') . '</a></p>'
    . '</form>';

// ---------------------------------------------------------------- table

$pager = new Pager(50, 'start');
$pager->setRowCount(Log::total($active));
$rows = Log::list($active, $pager->getRowsPerPage(), $pager->getCursor());
$table = '<table class="rex-table"><thead><tr><th>' . Ui::t('consent_kit_log_time') . '</th><th>' . Ui::t('consent_kit_log_id') . '</th><th>' . Ui::t('consent_kit_log_domain') . '</th><th>'
    . Ui::t('consent_kit_log_decision') . '</th><th>' . Ui::t('consent_kit_log_accepted') . '</th><th>' . Ui::t('consent_kit_log_rejected') . '</th><th>' . Ui::t('consent_kit_log_revision') . '</th><th>GPC</th><th>'
    . Ui::t('consent_kit_log_lang') . '</th></tr></thead><tbody>';
foreach ($rows as $r) {
    $cid = (string) $r['consent_id'];
    $table .= '<tr>'
        . '<td data-title="' . Ui::t('consent_kit_log_time') . '" class="rex-u-nowrap">' . escape((string) $r['created_at']) . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_id') . '">' . ('' !== $cid ? '<a href="' . escape(Url::currentBackendPage(['id' => $cid])) . '" title="' . escape($cid) . '"><code>' . escape(mb_substr($cid, 0, 8)) . '…</code></a>' : '–') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_domain') . '">' . escape((string) ($r['host'] ?? '')) . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_decision') . '">' . Ui::core(Log::ACTIONS[$r['action']] ?? (string) $r['action']) . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_accepted') . '">' . escape(implode(', ', (array) $r['accepted']) ?: '–') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_rejected') . '">' . escape(implode(', ', (array) $r['rejected']) ?: '–') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_revision') . '">' . ((int) $r['revision_id'] > 0 ? '<a href="' . escape(Url::currentBackendPage(['revision' => (int) $r['revision_id']])) . '">#' . (int) $r['revision_id'] . '</a>' : '–') . '</td>'
        . '<td data-title="GPC">' . ($r['gpc'] ? Ui::t('consent_kit_yes') : '–') . '</td>'
        . '<td data-title="' . Ui::t('consent_kit_log_lang') . '">' . escape((string) ($r['lang'] ?? '')) . '</td>'
        . '</tr>';
}
if ([] === $rows) {
    $table .= '<tr><td colspan="9">' . Ui::t('consent_kit_log_empty') . '</td></tr>';
}
$table .= '</tbody></table>';
$urls = new class($active) implements UrlProviderInterface {
    public function __construct(private readonly array $filters) {}

    public function getUrl(array $params = []): string
    {
        return Url::currentBackendPage($params + $this->filters);
    }
};
$table .= (string) new Pagination($pager, $urls)->render();

$retention = (int) Consent::settings()['retention'];
$purge = '<p>' . Ui::t('consent_kit_log_data_note') . '</p><p>' . ($retention > 0 ? Ui::t('consent_kit_log_retention', $retention) : Ui::t('consent_kit_log_retention_never')) . '</p>'
    . ($retention > 0 ? Ui::form($csrf, 'purge', Ui::button(Ui::t('consent_kit_log_purge'), '', ['data-size' => 'sm', 'data-confirm' => Ui::raw('consent_kit_log_purge_confirm', $retention)])) : '');

echo Ui::section(Ui::raw('consent_kit_log_figures'), $figures, table: true);
echo Ui::section(Ui::raw('consent_kit_log_filter_title'), $filter, true, [] === $active);
echo Ui::section(Ui::raw('consent_kit_log_entries', $pager->getRowCount()), $table, table: true);
echo Ui::section(Ui::raw('consent_kit_log_retention_title'), $purge, true, true);
