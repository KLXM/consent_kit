<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKitBase\Port\Theme;
use Override;

/**
 * Design of the website: with fluid the values of the style editor of the active kit (also the own style of a page or
 * section, Klxm\Fluid\Area) – otherwise none, the banner keeps its own defaults.
 */
final class RexTheme implements Theme
{
    #[Override]
    public function available(): bool
    {
        return null !== self::design();
    }

    #[Override]
    public function values(): array
    {
        $d = self::design();
        if (null === $d) {
            return [];
        }
        $out = [];
        foreach ($d->values() as $k => $v) {
            if (is_string($v) || is_int($v) || is_float($v)) {
                $out[(string) $k] = $v;
            }
        }

        return $out;
    }

    #[Override]
    public function darkScope(): string
    {
        // fluid: dark scheme by media query, a visitor choice sets data-theme on <html>
        return null !== self::design() ? ':root[data-theme="dark"]' : '';
    }

    #[Override]
    public function version(): string
    {
        return substr(md5((string) json_encode($this->values())), 0, 8);
    }

    private static function design(): ?object
    {
        if (!class_exists(\Klxm\Fluid\Kit::class)) {
            return null;
        }
        try {
            return \Klxm\Fluid\Kit::active()->design();
        } catch (\Throwable) {
            return null;
        }
    }
}
