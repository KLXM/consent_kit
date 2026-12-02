<?php

namespace Klxm\ConsentKit\Api;

use Klxm\ConsentKit\Endpoints;
use Klxm\ConsentKitBase\Http;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;

/** Still of a video behind a placeholder (index.php?rex-api-call=consent_kit_thumb&v=…&s=…) – signed addresses only, see core Thumbnail */
#[AsApiFunction('consent_kit_thumb')]
final class ThumbApi extends ApiFunction
{
    protected bool $published = true;
    protected bool $requiresCsrfProtection = false;

    #[Override]
    public function execute(): Result
    {
        Endpoints::send(Http::thumbnail($_GET));
    }
}
