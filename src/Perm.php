<?php

namespace Klxm\ConsentKit;

use Redaxo\Core\Security\Permission;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;

/** Permissions of consent_kit – admins have them */
final class Perm
{
    public const string MANAGE = 'consent_kit[]';
    /** Code of the services (HTML, JavaScript, CSP, events, variants, embed hosts, placeholder definitions), own presets */
    public const string CODE = 'consent_kit[code]';

    public static function register(): void
    {
        Permission::register(self::MANAGE, I18n::msg('consent_kit_perm'));
        Permission::register(self::CODE, I18n::msg('consent_kit_perm_code'));
    }

    public static function canEditCode(?User $user): bool
    {
        return null !== $user && ($user->admin || $user->hasPerm(self::CODE));
    }

    public static function has(?User $user): bool
    {
        return null !== $user && ($user->admin || $user->hasPerm(self::MANAGE));
    }
}
