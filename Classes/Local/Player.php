<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Service\Env;
use Psr\Http\Message\ResponseInterface;

/** The player of own sets that comes with the extension (stage 2). STAGE-2 PLACEHOLDER. */
final class Player
{
    public static function file(string $path): string
    {
        return '';
    }

    public static function sendFile(string $file, string $version): ResponseInterface
    {
        return Proxy::plain(404, 'Not found');
    }

    /** @return array{0:int,1:string} */
    public static function page(Env $env, string $token, string $theme, bool $review): array
    {
        return [404, 'Not found'];
    }

    public static function headers(): array
    {
        return ['Content-Type' => 'text/plain; charset=utf-8'];
    }

    public static function call(Env $env, string $path, array $call): ResponseInterface
    {
        return Proxy::plain(404, 'Not found');
    }
}
