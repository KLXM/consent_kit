<?php

namespace Klxm\ConsentKit;

use Attribute;

/**
 * A service of the consent banner in code – on a class extending {@see ConsentKitService}. Wins over the service with
 * the same key in the backend; without definition() values the preset of the same key is used.
 *
 *     #[AsConsentKitService('matomo')]
 *     final class Matomo extends ConsentKitService
 *     {
 *         public function definition(): array
 *         {
 *             return ['params' => ['matomo_url' => 'https://stats.example.org/', 'site_id' => '3']];
 *         }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsConsentKitService
{
    public function __construct(
        public string $key,
    ) {}
}
