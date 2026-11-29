<?php

namespace Klxm\ConsentKit;

/**
 * Base of a service in code ({@see AsConsentKitService}). definition() returns the fields of a service as in the
 * presets (consent_kit_base/presets/FORMAT.md) – only what differs from the preset of the same key, or everything for
 * an own service: name, group (necessary|functional|statistics|marketing|media), provider, privacy_url, description,
 * params, html_head, html_body, js_default, js_accept, js_revoke, gcm, embed_hosts, embed_only, items, active (default true).
 */
abstract class ConsentKitService
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [];
    }
}
