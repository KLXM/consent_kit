<?php

namespace Klxm\ConsentKit;

use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Table;

/**
 * Tables of consent_kit – created in install() (idempotent, runs on every `console migrate`). Columns as in the
 * shared core (klxm/consent_kit_base, Schema::JSON_COLUMNS), so services move 1:1 between KLXM Studio and REDAXO.
 */
final class Schema
{
    public const string SERVICE = 'rex_consent_kit_service';
    public const string REVISION = 'rex_consent_kit_revision';
    public const string LOG = 'rex_consent_kit_log';

    public const array TABLES = [self::SERVICE, self::REVISION, self::LOG];

    public static function install(): void
    {
        Table::get(self::SERVICE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('skey', 'varchar(60)'))
            ->ensureColumn(new Column('grp', 'varchar(20)', false, 'statistics'))
            ->ensureColumn(new Column('active', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('embed_only', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('prio', 'int(10)', false, '0'))
            ->ensureColumn(new Column('name', 'varchar(190)'))
            ->ensureColumn(new Column('description', 'mediumtext', true))
            ->ensureColumn(new Column('provider', 'text', true))
            ->ensureColumn(new Column('privacy_url', 'text', true))
            ->ensureColumn(new Column('third_country', 'varchar(190)', true))
            ->ensureColumn(new Column('params', 'mediumtext', true))
            ->ensureColumn(new Column('param_defs', 'mediumtext', true))
            ->ensureColumn(new Column('html_head', 'mediumtext', true))
            ->ensureColumn(new Column('html_body', 'mediumtext', true))
            ->ensureColumn(new Column('js_default', 'mediumtext', true))
            ->ensureColumn(new Column('js_accept', 'mediumtext', true))
            ->ensureColumn(new Column('js_revoke', 'mediumtext', true))
            ->ensureColumn(new Column('gcm', 'text', true))
            ->ensureColumn(new Column('embed_hosts', 'text', true))
            ->ensureColumn(new Column('csp', 'text', true))
            ->ensureColumn(new Column('items', 'mediumtext', true))
            ->ensureColumn(new Column('events', 'mediumtext', true))
            ->ensureColumn(new Column('variants', 'mediumtext', true))
            ->ensureColumn(new Column('hosts', 'text', true))
            ->ensureColumn(new Column('preset', 'varchar(60)', true))
            ->ensureColumn(new Column('sources', 'text', true))
            ->ensureColumn(new Column('verified', 'varchar(20)', true))
            ->ensureColumn(new Column('note', 'text', true))
            ->ensureColumn(new Column('createdate', 'datetime', true))
            ->ensureColumn(new Column('updatedate', 'datetime', true))
            ->ensureIndex(new Index('skey', ['skey'], Index::UNIQUE))
            ->ensure();
        Table::get(self::REVISION)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('host', 'varchar(190)'))
            ->ensureColumn(new Column('hash', 'varchar(64)'))
            ->ensureColumn(new Column('snapshot', 'mediumtext', true))
            ->ensureColumn(new Column('createdate', 'datetime', true))
            ->ensureIndex(new Index('host', ['host', 'id']))
            ->ensure();
        Table::get(self::LOG)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('consent_id', 'varchar(40)', true))
            ->ensureColumn(new Column('createdate', 'datetime'))
            ->ensureColumn(new Column('host', 'varchar(190)', true))
            ->ensureColumn(new Column('revision_id', 'int(10) unsigned', true))
            ->ensureColumn(new Column('action', 'varchar(20)'))
            ->ensureColumn(new Column('accepted', 'text', true))
            ->ensureColumn(new Column('rejected', 'text', true))
            ->ensureColumn(new Column('gpc', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('lang', 'varchar(10)', true))
            ->ensureIndex(new Index('createdate', ['createdate']))
            ->ensureIndex(new Index('consent_id', ['consent_id']))
            ->ensure();
    }
}
