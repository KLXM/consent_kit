<?php

namespace Klxm\ConsentKit;

use Redaxo\Core\Filesystem\File;

/** Simple rate limit for the public save endpoint (file in the cache folder of the addon; key is a hash, no IP) */
final class RateLimit
{
    /** Secret of this installation (created once, addon config) – the IP only ever goes into a keyed hash */
    public static function secret(): string
    {
        $addon = ConsentKitAddon::instance();
        $secret = (string) $addon->getConfig('secret', '');
        if (strlen($secret) < 32) {
            $secret = bin2hex(random_bytes(32));
            $addon->setConfig('secret', $secret);
        }

        return $secret;
    }

    public static function tooMany(string $key, int $max, int $seconds): bool
    {
        $file = ConsentKitAddon::instance()->getCachePath('rate/' . hash('sha256', $key) . '.json');
        $now = time();
        $hits = is_file($file) ? array_filter((array) json_decode((string) file_get_contents($file), true), static fn ($t): bool => is_int($t) && $t > $now - $seconds) : [];
        if (count($hits) >= $max) {
            return true;
        }
        $hits[] = $now;
        File::put($file, (string) json_encode(array_values($hits)));

        return false;
    }
}
