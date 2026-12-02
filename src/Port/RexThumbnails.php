<?php

namespace Klxm\ConsentKit\Port;

use Klxm\ConsentKit\ConsentKitAddon;
use Klxm\ConsentKit\RateLimit;
use Klxm\ConsentKitBase\Port\Thumbnails;
use Override;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Throwable;

/**
 * Stills of YouTube/Vimeo behind placeholders (core: Thumbnail): stored in the addon's assets (thumbs/), fetched with
 * the HTTP client of the core, endpoint index.php?rex-api-call=consent_kit_thumb (Api\ThumbApi).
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
        try {
            $response = Core::getHttpClient()->request('GET', $url, ['timeout' => 5, 'max_duration' => 8, 'headers' => ['User-Agent' => 'REDAXO consent_kit']]);

            return 200 === $response->getStatusCode() ? $response->getContent() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
