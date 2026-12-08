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
     * @param list<array{hash: string, source_lang: string, target_lang: string, source_text: string, translation: string, characters: int}> $segments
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

    /**
     * Forgets the pages that no longer exist, then the translations no page uses and
     * nobody asked for since $unusedSince. A translation that is still requested
     * stays, even if its page was not translated again since.
     *
     * @return array{pages: int, segments: int} number of forgotten pages and translations
     */
    public function cleanUp(int $unusedSince): array
    {
        $usage = $this->connectionPool->getConnectionForTable(self::USAGE_TABLE);
        $pageUids = \array_map('intval', $usage->createQueryBuilder()
            ->select('page_uid')->distinct()->from(self::USAGE_TABLE)
            ->executeQuery()->fetchFirstColumn());
        $existing = [];
        foreach (\array_chunk($pageUids, self::CHUNK) as $chunk) {
            // the default restrictions leave deleted pages out
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $existing = \array_merge($existing, \array_map('intval', $queryBuilder
                ->select('uid')->from('pages')
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->executeQuery()->fetchFirstColumn()));
        }
        // text outside of any page record, e.g. of a page uid 0 request, is kept with its pages
        $gone = \array_values(\array_diff($pageUids, $existing, [0]));
        foreach (\array_chunk($gone, self::CHUNK) as $chunk) {
            $queryBuilder = $usage->createQueryBuilder();
            $queryBuilder->delete(self::USAGE_TABLE)
                ->where($queryBuilder->expr()->in('page_uid', $queryBuilder->createNamedParameter($chunk, ArrayParameterType::INTEGER)))
                ->executeStatement();
        }

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $segment = $connection->quoteIdentifier(self::TABLE);
        $usageTable = $connection->quoteIdentifier(self::USAGE_TABLE);
        $hash = $connection->quoteIdentifier('hash');
        $segments = $connection->executeStatement(
            'DELETE FROM ' . $segment . ' WHERE ' . $connection->quoteIdentifier('last_used') . ' < ?'
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $usageTable . ' WHERE ' . $usageTable . '.' . $hash . ' = ' . $segment . '.' . $hash . ')',
            [$unusedSince],
            [Connection::PARAM_INT]
        );

        return ['pages' => \count($gone), 'segments' => (int)$segments];
    }

    /**
     * Per target language: stored translations, the characters DeepL billed for them,
     * and the characters taken from the memory instead of DeepL since.
     *
     * @return array<string, array{segments: int, characters: int, reused: int}>
     */
    public function statistics(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $rows = $queryBuilder
            ->select('target_lang')
            ->addSelectLiteral(
                'COUNT(*) AS ' . $queryBuilder->quoteIdentifier('segments'),
                'SUM(' . $queryBuilder->quoteIdentifier('characters') . ') AS ' . $queryBuilder->quoteIdentifier('characters'),
                'SUM(' . $queryBuilder->quoteIdentifier('hits') . ' * ' . $queryBuilder->quoteIdentifier('characters') . ') AS ' . $queryBuilder->quoteIdentifier('reused')
            )
            ->from(self::TABLE)
            ->groupBy('target_lang')
            ->orderBy('target_lang')
            ->executeQuery()
            ->fetchAllAssociative();
        $statistics = [];
        foreach ($rows as $row) {
            $statistics[(string)$row['target_lang']] = [
                'segments' => (int)$row['segments'],
                'characters' => (int)$row['characters'],
                'reused' => (int)$row['reused'],
            ];
        }
        return $statistics;
    }

    /**
     * False until the tables were created after an update. Asked on every translated
     * request, so it costs one query that reads no row.
     */
    public function isAvailable(): bool
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        try {
            foreach ([self::TABLE, self::USAGE_TABLE] as $table) {
                $connection->executeQuery('SELECT 1 FROM ' . $connection->quoteIdentifier($table) . ' WHERE 1 = 0')->free();
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
