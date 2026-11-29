<?php

namespace Klxm\ConsentKit\Api;

use Klxm\ConsentKit\Endpoints;
use Klxm\ConsentKitBase\Http;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;
use Redaxo\Core\Core;

/**
 * Cookie scanner of the page „Werkzeuge“ (backend only, CSRF token in the address): names found by consent-scan.mjs
 * → Http::scan(), which checks same origin and the permission (Context::canManage()).
 */
#[AsApiFunction('consent_kit_scan')]
final class ScanApi extends ApiFunction
{
    #[Override]
    public function execute(): Result
    {
        $r = Core::getRequest();
        if ('POST' !== $r->getMethod()) {
            Endpoints::send([405, ['Allow' => 'POST', 'Content-Type' => 'text/plain; charset=utf-8'], 'Method not allowed']);
        }
        $body = json_decode((string) $r->getContent(), true);
        Endpoints::send(Http::scan(is_array($body) ? $body : [], $r->server->all(), $r->getHttpHost()));
    }
}
