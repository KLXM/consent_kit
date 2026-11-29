<?php

namespace Klxm\ConsentKit;

use Redaxo\Core\Security\Permission;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;

/** Permission of consent_kit – admins have it */
final class Perm
{
    public const string MANAGE = 'consent_kit[]';

    public static function register(): void
    {
        Permission::register(self::MANAGE, I18n::msg('consent_kit_perm'));
    }

    public static function has(?User $user): bool
    {
        return null !== $user && ($user->admin || $user->hasPerm(self::MANAGE));
    }
}
