<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Api;

/** An error of a call to Qwissit: code of the server (e.g. license_required) or of the connection (unreachable). */
final class ApiError extends \RuntimeException
{
    public string $codeName;
    public int $status;

    public function __construct(string $codeName, int $status = 0, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $codeName);
        $this->codeName = $codeName;
        $this->status = $status;
    }
}
