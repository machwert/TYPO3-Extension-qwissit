<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use Makewert\Qwissit\Service\Db;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Whether a question of an own set is complete: a text, 2–6 answers with text, at least one of them right. The
 * field "incomplete" of the original keeps the answer, so rounds, learning page and counts leave such a question
 * out with one condition.
 */
final class Questions
{
    /** The original question a record of the question or answer table belongs to (0 = none). */
    public static function originalOf(string $table, int $uid): int
    {
        if ($table === Sets::ANSWER) {
            $uid = (int)Db::one(Sets::ANSWER, 'SELECT parentid FROM ' . Sets::ANSWER . ' WHERE uid = ?', [$uid]);
            $table = Sets::QUESTION;
        }
        if ($table !== Sets::QUESTION || $uid <= 0) {
            return 0;
        }
        $row = Db::row(Sets::QUESTION, 'SELECT uid, sys_language_uid, l10n_parent FROM ' . Sets::QUESTION . ' WHERE uid = ?', [$uid]);
        if ($row === null) {
            return 0;
        }
        return (int)$row['sys_language_uid'] > 0 && (int)$row['l10n_parent'] > 0 ? (int)$row['l10n_parent'] : (int)$row['uid'];
    }

    /**
     * What is missing in a question: list of reasons, empty if it is complete.
     *
     * @param string $text text of the question
     * @param list<array{t:string,right:bool}> $answers answers with text
     * @return string[]
     */
    public static function problems(string $text, array $answers): array
    {
        $problems = [];
        if (trim($text) === '') {
            $problems[] = T::__('The question has no text.');
        }
        if (count($answers) < Sets::MIN_ANSWERS) {
            $problems[] = T::__('At least 2 answers are needed.');
        } elseif (count($answers) > Sets::MAX_ANSWERS) {
            $problems[] = T::__('At most 6 answers are possible.');
        }
        if ($answers !== [] && !array_filter(array_column($answers, 'right'))) {
            $problems[] = T::__('Mark at least one answer as right.');
        }
        return $problems;
    }

    /**
     * Check questions (originals) and store the field "incomplete"; with $flash the editor gets a message per
     * incomplete question.
     *
     * @param int[] $ids
     * @return array<int,string[]> incomplete questions with their reasons
     */
    public static function check(array $ids, bool $flash = false): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        if ($flash) {
            T::useBackendUser();
        }
        $rows = Db::rows(Sets::QUESTION, 'SELECT uid, question, incomplete FROM ' . Sets::QUESTION . ' WHERE uid IN (' . Db::marks($ids) . ') AND deleted = 0', $ids);
        $answers = Db::rows(Sets::ANSWER, 'SELECT parentid, text, correct FROM ' . Sets::ANSWER . ' WHERE deleted = 0 AND hidden = 0 AND sys_language_uid IN (0, -1) AND parentid IN (' . Db::marks($ids) . ')', $ids);
        $by = [];
        foreach ($answers as $answer) {
            if (trim((string)$answer['text']) !== '') {
                $by[(int)$answer['parentid']][] = ['t' => (string)$answer['text'], 'right' => (bool)$answer['correct']];
            }
        }
        $incomplete = [];
        foreach ($rows as $row) {
            $id = (int)$row['uid'];
            $problems = self::problems((string)$row['question'], $by[$id] ?? []);
            $flag = $problems !== [] ? 1 : 0;
            if ($flag !== (int)$row['incomplete']) {
                Db::update(Sets::QUESTION, ['incomplete' => $flag], ['uid' => $id]);
                // translations follow the original
                Db::update(Sets::QUESTION, ['incomplete' => $flag], ['l10n_parent' => $id]);
            }
            if ($problems !== []) {
                $incomplete[$id] = $problems;
                if ($flash) {
                    self::flash((string)$row['question'], $problems);
                }
            }
        }
        return $incomplete;
    }

    private static function flash(string $question, array $problems): void
    {
        $title = trim($question) !== '' ? T::f('Question “%s” is incomplete', mb_strimwidth(trim($question), 0, 60, '…')) : T::__('A question is incomplete');
        $text = implode(' ', $problems) . ' ' . T::__('It does not appear in rounds or on the learning page until then.');
        try {
            if (class_exists(\TYPO3\CMS\Core\Type\ContextualFeedbackSeverity::class)) {
                $severity = \TYPO3\CMS\Core\Type\ContextualFeedbackSeverity::WARNING;
            } else {
                // TYPO3 11 only: the enum exists from 12 on.
                // @extensionScannerIgnoreLine
                $severity = FlashMessage::WARNING;
            }
            $message = GeneralUtility::makeInstance(FlashMessage::class, $text, $title, $severity, true);
            GeneralUtility::makeInstance(FlashMessageService::class)->getMessageQueueByIdentifier()->enqueue($message);
        } catch (\Throwable $e) {
            // no backend session (command line): the field is set all the same
        }
    }
}
