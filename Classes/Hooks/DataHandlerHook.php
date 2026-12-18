<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Hooks;

use Makewert\Qwissit\Frontend\PageCache;
use Makewert\Qwissit\Local\Questions;
use Makewert\Qwissit\Local\Sets;
use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\Privacy;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * DataHandler: a frontend user is deleted – the results here and the data at Qwissit go as well. A question of an
 * own set or one of its answers is saved, moved, hidden or deleted – the question is checked again: without text,
 * with fewer than 2 or more than 6 answers or without a right one it is marked incomplete (left out of rounds
 * and counts) and the editor gets a message.
 */
final class DataHandlerHook
{
    private const OWN_SETS = [Sets::SET, Sets::COURSE, Sets::QUESTION, Sets::ANSWER];

    /** @var array<int,true> questions to check after this call of the DataHandler */
    private array $touched = [];

    public function processCmdmap_postProcess(string $command, string $table, $id, $value, DataHandler $dataHandler): void
    {
        // After the command, and only when TYPO3 really deleted the user: a delete it refuses (no right on the record
        // or its folder) must not take the results along.
        if ($command === 'delete' && $table === 'fe_users' && (int)$id > 0
            && Db::row('fe_users', 'SELECT uid FROM fe_users WHERE uid = ? AND deleted = 0', [(int)$id]) === null) {
            Privacy::forgetUser((int)$id);
        }
        if (in_array($table, self::OWN_SETS, true) || ($table === 'tt_content' && self::learningContent([(int)$id]))) {
            // Pages with elements show sets, courses and the learning page as they were when cached.
            PageCache::flushElementPages();
        }
        if ($table === Sets::ANSWER || $table === Sets::QUESTION) {
            $this->remember($table, (int)$id);
            // Undelete, move or copy: check right away, there is no afterAllOperations for commands.
            Questions::check(array_keys($this->touched), true);
            $this->touched = [];
        }
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $content = [];
        foreach (array_keys($dataHandler->datamap['tt_content'] ?? []) as $id) {
            $content[] = is_numeric($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        }
        if (array_intersect(self::OWN_SETS, array_keys($dataHandler->datamap)) !== [] || self::learningContent($content)) {
            PageCache::flushElementPages();
        }
        foreach ([Sets::QUESTION, Sets::ANSWER] as $table) {
            foreach (array_keys($dataHandler->datamap[$table] ?? []) as $id) {
                $uid = is_numeric($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
                $this->remember($table, $uid);
            }
        }
        if ($this->touched !== []) {
            Questions::check(array_keys($this->touched), true);
            $this->touched = [];
        }
    }

    /** Is one of these content elements part of the learning page of a course (also deleted ones)? */
    private static function learningContent(array $uids): bool
    {
        $uids = array_values(array_filter(array_map('intval', $uids)));
        if ($uids === []) {
            return false;
        }
        return Db::rows('tt_content', 'SELECT uid FROM tt_content WHERE tx_qwissit_course > 0 AND uid IN (' . Db::marks($uids) . ')', $uids) !== [];
    }

    private function remember(string $table, int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        $question = Questions::originalOf($table, $uid);
        if ($question > 0) {
            $this->touched[$question] = true;
        }
    }
}
