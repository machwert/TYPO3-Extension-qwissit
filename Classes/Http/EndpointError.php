<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Http;

/** A refused call of an endpoint (status and English message, translated on the way out). */
final class EndpointError extends \RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}
