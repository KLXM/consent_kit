<?php

use Klxm\ConsentKitBase\Log;
use Klxm\ConsentKitBase\Ports;
use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use Redaxo\Core\View\View;

echo View::title(I18n::msg('consent_kit_title'));
if (!Ports::store()->ready()) {
    echo Message::warning(I18n::msg('consent_kit_not_ready'));

    return;
}
// purge old log entries on the side (at most once a day) – in addition to the cronjob consent:purge
Log::maybePurge();
Controller::includeCurrentPageSubPath();
