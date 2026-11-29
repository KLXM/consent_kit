<?php

namespace Klxm\ConsentKit\Api;

use Klxm\ConsentKit\Endpoints;
use Klxm\ConsentKitBase\Http;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;

/** Public endpoint without clean URLs (index.php?rex-api-call=consent_kit_js) – see Endpoints */
#[AsApiFunction('consent_kit_js')]
final class JsApi extends ApiFunction
{
    protected bool $published = true;
    protected bool $requiresCsrfProtection = false;

    #[Override]
    public function execute(): Result
    {
        Endpoints::send(Http::code((string) ($_GET['file'] ?? ''), $_GET));
    }
}
