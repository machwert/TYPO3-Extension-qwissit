<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Event;

/**
 * A result of a round was stored on this site (PSR-14). Listeners can give points, send a certificate, mark a
 * course as done. Fields of the row: source (0 Qwissit set, 1 own set), attempt_id, activity, content_uid, page,
 * learner (pseudonym), fe_user (0 for guests), set_id, course_id, mode (easy, medium, hard, extra, exam, trial),
 * grade (percent), correct, total, finished_at (Unix time), pass (percent of the element, 0 = none), passed,
 * site (identifier of the site).
 */
final class ResultSavedEvent
{
    private array $row;

    public function __construct(array $row)
    {
        $this->row = $row;
    }

    public function getRow(): array
    {
        return $this->row;
    }

    public function getFrontendUserId(): int
    {
        return (int)$this->row['fe_user'];
    }

    public function getGrade(): int
    {
        return (int)$this->row['grade'];
    }

    public function isPassed(): bool
    {
        return (bool)$this->row['passed'];
    }

    public function getMode(): string
    {
        return (string)$this->row['mode'];
    }

    public function getContentUid(): int
    {
        return (int)$this->row['content_uid'];
    }

    public function getSiteIdentifier(): string
    {
        return (string)$this->row['site'];
    }
}
