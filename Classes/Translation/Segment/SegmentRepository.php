<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "wr_deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Translation\Segment;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Stores paid translations of segments. Unlike the page cache it is not flushed:
 * a row is the result of a DeepL request and only garbage collection removes it.
 */
class SegmentRepository
{
    public const TABLE = 'tx_deepl_segment';
    public const USAGE_TABLE = 'tx_deepl_segment_usage';
    private const CHUNK = 500;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @param list<string> $hashes
     * @return array<string, string> translation by hash
     */
    public function findTranslations(array $hashes): array
    {
        $translations = [];
        foreach (\array_chunk(\array_values(\array_unique($hashes)), self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
            $rows = $queryBuilder
                ->select('hash', 'translation')
                ->from(self::TABLE)
                ->where($queryBuilder->expr()->in('hash', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::STRING)))
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $translations[(string)$row['hash']] = (string)$row['translation'];
            }
        }
        return $translations;
    }

    /**
     * @param list<string> $hashes
     */
    public function markUsed(array $hashes, int $timestamp): void
    {
        foreach (\array_chunk(\array_values(\array_unique($hashes)), self::CHUNK) as $chunk) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
            $queryBuilder
                ->update(self::TABLE)
                ->set('last_used', $timestamp)
                ->set('hits', $queryBuilder->quoteIdentifier('hits') . ' + 1', false)
                ->where($queryBuilder->expr()->in('hash', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::STRING)))
                ->executeStatement();
        }
    }

    /**
     * @param list<array{hash: string, source_lang: string, target_lang: string, source_text: string, translation: string}> $segments
     */
    public function add(array $segments, int $timestamp): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        foreach ($segments as $segment) {
            try {
                $connection->insert(self::TABLE, $segment + ['crdate' => $timestamp, 'last_used' => $timestamp]);
            } catch (UniqueConstraintViolationException) {
                // translated by a parallel request in the meantime
            }
        }
    }

    /**
     * @param list<array{content_uid: int, hash: string}> $usages
     */
    public function replaceUsage(int $pageUid, string $targetLanguage, array $usages): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::USAGE_TABLE);
        $connection->delete(self::USAGE_TABLE, ['page_uid' => $pageUid, 'target_lang' => $targetLanguage]);
        $rows = [];
        foreach ($usages as $usage) {
            $rows[$usage['content_uid'] . ':' . $usage['hash']] = [$pageUid, $usage['content_uid'], $targetLanguage, $usage['hash']];
        }
        foreach (\array_chunk(\array_values($rows), self::CHUNK) as $chunk) {
            $connection->bulkInsert(
                self::USAGE_TABLE,
                $chunk,
                ['page_uid', 'content_uid', 'target_lang', 'hash'],
                [Connection::PARAM_INT, Connection::PARAM_INT, Connection::PARAM_STR, Connection::PARAM_STR]
            );
        }
    }
}
