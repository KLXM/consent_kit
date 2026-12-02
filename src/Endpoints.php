<?php

namespace Klxm\ConsentKit;

use Klxm\ConsentKitBase\Http;
use Redaxo\Core\Core;
use Redaxo\Core\Http\Response;

/**
 * Public endpoints of the shared core: with klxm/routes at /consent/save, /consent/js/{file}, /consent/style.css
 * (#[AsRoutesEndpoint], found by routes), otherwise as API functions (src/Api).
 */
final class Endpoints
{
    #[\Klxm\Routes\Attribute\AsRoutesEndpoint('/consent/*')]
    public static function route(string $path, string $rest = ''): void
    {
        $rest = '' !== $rest ? $rest : substr($path, strlen('/consent/'));
        match (true) {
            'save' === $rest => self::save(),
            'style.css' === $rest => self::send(Http::style($_GET)),
            'thumb' === $rest => self::send(Http::thumbnail($_GET)),
            str_starts_with($rest, 'js/') => self::send(Http::code(substr($rest, 3), $_GET)),
            default => self::send([404, ['Content-Type' => 'text/plain; charset=utf-8'], 'Not found']),
        };
    }

    public static function save(): never
    {
        $r = Core::getRequest();
        if ('POST' !== $r->getMethod()) {
            self::send([405, ['Allow' => 'POST', 'Content-Type' => 'text/plain; charset=utf-8'], 'Method not allowed']);
        }
        if (RateLimit::tooMany('consent:' . substr(hash_hmac('sha256', (string) $r->getClientIp(), RateLimit::secret()), 0, 24), 60, 600)) {
            self::send([429, ['Content-Type' => 'application/json'], '{"ok":false,"error":"rate"}']);
        }
        $body = json_decode((string) $r->getContent(), true);
        $post = is_array($body) ? $body : $r->request->all();
        self::send(Http::save($post, $r->server->all(), $r->getHttpHost(), $r->isSecure(), self::basePath()));
    }

    /** @param array{0: int, 1: array<string, string>, 2: string} $reply */
    public static function send(array $reply): never
    {
        [$status, $headers, $body] = $reply;
        Response::cleanOutputBuffers();
        http_response_code($status);
        foreach ($headers as $k => $v) {
            header($k . ': ' . $v, 'Set-Cookie' !== $k);
        }
        echo $body;
        exit;
    }

    private static function basePath(): string
    {
        $p = (string) parse_url(\Redaxo\Core\Filesystem\Url::absoluteBase(), PHP_URL_PATH);

        return '' !== $p ? rtrim($p, '/') . '/' : '/';
    }
}
