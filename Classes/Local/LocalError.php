<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

/** An error of a round of an own set: HTTP status and a stable code, as the server of Qwissit answers. */
final class LocalError extends \RuntimeException
{
    public int $status;
    public string $codeName;

    public function __construct(int $status = 400, string $codeName = 'local', string $message = '')
    {
        parent::__construct($message !== '' ? $message : $codeName);
        $this->status = $status;
        $this->codeName = $codeName;
    }

    /** Body of the answer, as the server sends it. */
    public function body(): array
    {
        return ['error' => $this->codeName, 'message' => $this->getMessage()];
    }
}
