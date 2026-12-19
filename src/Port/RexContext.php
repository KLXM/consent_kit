<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKit\ConsentKitAddon;
use Klxm\ConsentKit\Perm;
use Klxm\ConsentKitBase\Port\Context;
use Override;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;

/**
 * Request and installation in REDAXO 6. Domains: with klxm/routes one banner per website ('main' = main website, other
 * keys = further websites with their own domains); with YRewrite one per domain ('main', 'domain:{id}'); otherwise only 'main'. Endpoints: with routes clean addresses
 * (/consent/…), otherwise the API functions of the core (index.php?rex-api-call=consent_kit_…).
 */
final class RexContext implements Context
{
    #[Override]
    public function enabled(): bool
    {
        return (bool) ConsentKitAddon::instance()->getConfig('enabled', true);
    }

    #[Override]
    public function siteKey(): string
    {
        return self::routes() ? \Klxm\Routes\Router::site()->key : 'main';
    }

    #[Override]
    public function domainId(): string
    {
        if (!self::routes() && self::yrewrite()) {
            return self::yId(\Yakamara\YRewrite\YRewrite::getCurrentDomain());
        }

        return $this->siteKey();
    }

    #[Override]
    public function domains(): array
    {
        if (!self::routes() && self::yrewrite()) {
            $out = [];
            foreach (\Yakamara\YRewrite\YRewrite::getDomains() as $d) {
                $out[self::yId($d)] = ('default' === $d->getName() ? $this->hostOf('main') : $d->getName()) . ' (YRewrite)';
            }

            return $out ?: ['main' => $this->hostOf('main')];
        }
        if (!self::routes()) {
            return ['main' => $this->hostOf('main')];
        }
        $out = [];
        foreach (\Klxm\Routes\Sites::all() as $site) {
            $out[$site->key] = $site->name . ' (' . $this->hostOf($site->key) . ')';
        }

        return $out ?: ['main' => $this->hostOf('main')];
    }

    #[Override]
    public function hostOf(string $domainId): string
    {
        $host = '';
        if (!self::routes() && self::yrewrite()) {
            foreach (\Yakamara\YRewrite\YRewrite::getDomains() as $d) {
                if (self::yId($d) === $domainId && 'default' !== $d->getName()) {
                    $host = $d->getHost();
                }
            }
        }
        if (self::routes() && null !== ($site = \Klxm\Routes\Sites::get($domainId))) {
            $host = \Klxm\Routes\Sites::primary($site)?->host ?? '';
        }
        if ('' === $host) {
            $host = (string) (parse_url(Url::absoluteBase(), PHP_URL_HOST) ?: self::requestHost());
        }

        return (string) preg_replace(['~:\d+$~', '~^www\.~'], '', strtolower($host));
    }

    #[Override]
    public function ownHosts(): array
    {
        $hosts = [$this->hostOf('main'), strtolower(self::requestHost())];
        if (self::routes()) {
            foreach (\Klxm\Routes\Sites::domains() as $d) {
                $hosts[] = strtolower($d->host);
            }
        } elseif (self::yrewrite()) {
            foreach (\Yakamara\YRewrite\YRewrite::getDomains() as $d) {
                $hosts[] = strtolower($d->getHost());
            }
        }
        $out = [];
        foreach ($hosts as $h) {
            $h = (string) preg_replace('~:\d+$~', '', $h);
            if ('' !== $h) {
                $out[] = $h;
                $out[] = str_starts_with($h, 'www.') ? substr($h, 4) : 'www.' . $h;
            }
        }

        return array_values(array_unique($out));
    }

    #[Override]
    public function url(string $path): string
    {
        if (self::routes()) {
            return rtrim(\Klxm\Routes\Router::base(), '/') . $path;
        }

        return match (true) {
            '/consent/save' === $path => Url::frontendController(['rex-api-call' => 'consent_kit_save']),
            '/consent/style.css' === $path => Url::frontendController(['rex-api-call' => 'consent_kit_style']),
            str_starts_with($path, '/consent/js/') => Url::frontendController(['rex-api-call' => 'consent_kit_js', 'file' => '']),
            default => $path,
        };
    }

    #[Override]
    public function asset(string $path): string
    {
        $file = ConsentKitAddon::instance()->getAssetsPath($path);

        return ConsentKitAddon::instance()->getAssetsUrl($path) . (is_file($file) ? '?v=' . substr(md5((string) filemtime($file)), 0, 8) : '');
    }

    #[Override]
    public function assetPath(string $path): string
    {
        return ConsentKitAddon::instance()->getAssetsPath($path);
    }

    #[Override]
    public function presetsDir(): string
    {
        return ConsentKitAddon::instance()->getDataPath('presets');
    }

    #[Override]
    public function isAdmin(): bool
    {
        return Core::isBackend();
    }

    #[Override]
    public function canManage(): bool
    {
        return Perm::has(Core::getUser());
    }

    #[Override]
    public function canEditCode(): bool
    {
        return PHP_SAPI === 'cli' || Perm::canEditCode(Core::getUser());
    }

    /** Host of the current request ('' on the console) */
    private static function requestHost(): string
    {
        try {
            return Core::getRequest()->getHost();
        } catch (\Throwable) {
            return '';
        }
    }

    /** YRewrite (REDAXO 6 port) – used for domains when routes is not installed */
    private static function yrewrite(): bool
    {
        return class_exists(\Yakamara\YRewrite\YRewrite::class);
    }

    /** Domain id of a YRewrite domain: 'main' for the default domain, otherwise 'domain:{id}' (as in REDAXO 5) */
    private static function yId(?object $d): string
    {
        return null === $d || 'default' === $d->getName() || null === $d->getId() ? 'main' : 'domain:' . $d->getId();
    }

    private static function routes(): bool
    {
        return class_exists(\Klxm\Routes\Router::class);
    }
}
