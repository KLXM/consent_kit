<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKit\ConsentKitAddon;
use Klxm\ConsentKit\RateLimit;
use Klxm\ConsentKitBase\Port\Thumbnails;
use Klxm\Proxy\Proxy;
use Override;
use Redaxo\Core\Filesystem\Url;

/**
 * Stills of YouTube/Vimeo behind placeholders (core: Thumbnail): stored in the addon's assets (thumbs/), fetched through
 * the central proxy (klxm/proxy, source "video"), endpoint index.php?rex-api-call=consent_kit_thumb (Api\ThumbApi).
 */
final class RexThumbnails implements Thumbnails
{
    #[Override]
    public function directory(): string
    {
        return ConsentKitAddon::instance()->getAssetsPath('thumbs/');
    }

    #[Override]
    public function fileUrl(string $name): string
    {
        return ConsentKitAddon::instance()->getAssetsUrl('thumbs/' . $name);
    }

    #[Override]
    public function endpointUrl(string $video, string $signature): string
    {
        return Url::frontendController(['rex-api-call' => 'consent_kit_thumb', 'v' => $video, 's' => $signature]);
    }

    #[Override]
    public function secret(): string
    {
        return RateLimit::secret();
    }

    #[Override]
    public function download(string $url): ?string
    {
        // central proxy (klxm/proxy), source "video": allow list, size and type checks, cache shared with other addons
        return Proxy::get($url, 'video')?->body();
    }
}
