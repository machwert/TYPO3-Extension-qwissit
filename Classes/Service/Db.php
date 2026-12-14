<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Service;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Thin layer over the database of TYPO3: only methods that have the same name in Doctrine DBAL 2.13 (TYPO3 11),
 * 3 (12) and 4 (13, 14). Plain SQL with "?" placeholders, no features of one database only.
 */
final class Db
{
    public static function connection(string $table): Connection
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
    }

    /** @return list<array<string,mixed>> */
    public static function rows(string $table, string $sql, array $params = []): array
    {
        return self::connection($table)->executeQuery($sql, array_values($params))->fetchAllAssociative();
    }

    /** @return array<string,mixed>|null */
    public static function row(string $table, string $sql, array $params = []): ?array
    {
        $row = self::connection($table)->executeQuery($sql, array_values($params))->fetchAssociative();
        return is_array($row) ? $row : null;
    }

    /** @return mixed first column of the first row, null if there is none */
    public static function one(string $table, string $sql, array $params = [])
    {
        $value = self::connection($table)->executeQuery($sql, array_values($params))->fetchOne();
        return $value === false ? null : $value;
    }

    public static function execute(string $table, string $sql, array $params = []): int
    {
        return (int)self::connection($table)->executeStatement($sql, array_values($params));
    }

    /** Insert a row and give its uid. */
    public static function insert(string $table, array $row): int
    {
        $connection = self::connection($table);
        $connection->insert($table, $row);
        return (int)$connection->lastInsertId();
    }

    public static function update(string $table, array $row, array $where): int
    {
        return (int)self::connection($table)->update($table, $row, $where);
    }

    public static function delete(string $table, array $where): int
    {
        return (int)self::connection($table)->delete($table, $where);
    }

    /** "?, ?, ?" for a list in IN (…). */
    public static function marks(array $values): string
    {
        return implode(', ', array_fill(0, max(1, count($values)), '?'));
    }
}
