<?php

namespace Klxm\ConsentKit;

use Attribute;

/**
 * Settings and design of the banner in code – on a class extending {@see ConsentKitSettings}. Fixed values are shown
 * read-only in the backend.
 *
 *     #[AsConsentKitSettings]
 *     final class Consent extends ConsentKitSettings
 *     {
 *         public function settings(): array { return ['layout' => 'bar', 'open_mode' => 'on_demand', 'privacy' => 'redaxo://12']; }
 *         public function design(): array { return ['accent' => '#0B5FFF', 'radius' => 4]; }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsConsentKitSettings {}
