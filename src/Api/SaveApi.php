<?php

namespace Klxm\ConsentKit\Api;

use Klxm\ConsentKit\Endpoints;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;

/** Public endpoint without clean URLs (index.php?rex-api-call=consent_kit_save) – see Endpoints */
#[AsApiFunction('consent_kit_save')]
final class SaveApi extends ApiFunction
{
    protected bool $published = true;
    protected bool $requiresCsrfProtection = false;

    #[Override]
    public function execute(): Result
    {
        Endpoints::save();
    }
}
