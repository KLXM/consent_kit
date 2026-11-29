<?php

namespace Klxm\ConsentKit;

/**
 * Base of the settings in code ({@see AsConsentKitSettings}). Keys of settings(): see Klxm\ConsentKitBase\Schema::SETTING_DEFAULTS
 * (layout, position, theme, dismiss, open_mode, only_needed, trigger, footer_link, banner_groups, days, reload, gpc,
 * gcm_redaction, gcm_passthrough, gcm_wait, retention, privacy, imprint). Keys of design(): colours bg, text, muted,
 * border, line, accent, button_bg, button_text, button_border (each also „@dark“) and radius, button_radius, width, font_size.
 */
abstract class ConsentKitSettings
{
    /** @return array<string, mixed> */
    public function settings(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function design(): array
    {
        return [];
    }
}
