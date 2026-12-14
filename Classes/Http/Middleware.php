<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Http;

use Makewert\Qwissit\Service\Env;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Answers the addresses of the extension below the base of every site language, after the site and the frontend
 * user are known and before a page is looked for:
 *   <language base>_qwissit/api/<route>  endpoints of the content element's script (JSON, same origin only)
 *   <language base>_qwissit/p/<path>     the proxy to Qwissit
 */
final class Middleware implements MiddlewareInterface
{
    public const ROUTES = ['pane', 'start', 'learning', 'result', 'course', 'overview'];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (!str_contains($path, '/_qwissit/')) {
            return $handler->handle($request);
        }
        $env = Env::fromRequest($request);
        if ($env === null) {
            return $handler->handle($request);
        }
        $prefix = $env->languagePath() . '_qwissit/';
        if (!str_starts_with($path, $prefix)) {
            return $handler->handle($request);
        }
        $rest = substr($path, strlen($prefix));
        $method = strtoupper($request->getMethod());
        if (str_starts_with($rest, 'p/')) {
            return (new Proxy($env))->handle($method, '/' . substr($rest, 2));
        }
        if (str_starts_with($rest, 'api/')) {
            return $this->api($env, $request, $method, substr($rest, 4));
        }
        return Proxy::plain(404, 'Not found');
    }

    private function api(Env $env, ServerRequestInterface $request, string $method, string $route): ResponseInterface
    {
        if ($method !== 'POST' || !in_array($route, self::ROUTES, true)) {
            return $this->json(Endpoints::error(404, 'Not found.'));
        }
        // No token in the page (pages come from the page cache): only calls of this site's own pages count. A call
        // with JSON from another origin needs a preflight this site never allows; Origin and Sec-Fetch-Site are
        // checked on top.
        $type = strtolower($request->getHeaderLine('Content-Type'));
        $origin = $request->getHeaderLine('Origin');
        $own = $request->getUri()->getScheme() . '://' . $request->getUri()->getAuthority();
        $fetchSite = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        if (!str_starts_with($type, 'application/json') || ($origin !== '' && strcasecmp($origin, $own) !== 0) || ($fetchSite !== '' && $fetchSite !== 'same-origin')) {
            return $this->json(Endpoints::error(403, 'Not found.'));
        }
        $data = (string)$request->getBody();
        $body = strlen($data) <= 8192 ? json_decode($data, true) : null;
        if (!is_array($body)) {
            return $this->json(Endpoints::error(400, 'Not found.'));
        }
        $endpoints = new Endpoints($env, $body);
        $response = $this->json($endpoints->handle($route));
        foreach ($endpoints->cookies as $name => $value) {
            $cookie = rawurlencode($name) . '=' . rawurlencode($value) . '; Path=/; Max-Age=' . (365 * 86400) . '; HttpOnly; SameSite=Lax' . ($env->isHttps() ? '; Secure' : '');
            $response = $response->withAddedHeader('Set-Cookie', $cookie);
        }
        return $response;
    }

    private function json(array $answer): ResponseInterface
    {
        return (new JsonResponse($answer[1], $answer[0]))
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
    }
}
