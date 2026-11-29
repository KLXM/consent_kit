<?php

namespace Klxm\ConsentKit\Module;

use Klxm\ConsentKitBase\Consent;
use Override;
use Redaxo\Core\Content\AsModule;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Translation\Translatable;

/**
 * „Dienste und Cookies (Übersicht)“ for the privacy policy: all active services of the website with provider, purpose,
 * third country, privacy policy and storage entries – always up to date with the consent settings.
 */
#[AsModule('consent_kit_overview', new Translatable('consent_kit_module_overview'))]
final class OverviewModule extends Module
{
    #[Override]
    public function output(): string
    {
        return Consent::overview() . '<p><a href="#cookie-einstellungen" data-consent-open>' . \Redaxo\Core\View\escape(\Klxm\ConsentKitBase\I18n::site('Datenschutz-Einstellungen')) . '</a></p>';
    }
}
