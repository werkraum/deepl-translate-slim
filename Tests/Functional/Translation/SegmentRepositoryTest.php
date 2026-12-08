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

namespace Werkraum\DeeplTranslate\Tests\Functional\Translation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;

final class SegmentRepositoryTest extends FunctionalTestCase
{
    private const DAY = 86400;

    protected array $testExtensionsToLoad = ['werkraum/deepl-translate-slim'];

    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = 100 * self::DAY;
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Start']);
        $pages->insert('pages', ['uid' => 2, 'pid' => 1, 'title' => 'Gelöscht', 'deleted' => 1]);
    }

    #[Test]
    public function cleanUpForgetsTranslationsNoPageUsesThatWereNotRequestedForLong(): void
    {
        $this->addSegment('used-old', $this->now - 200 * self::DAY);
        $this->addSegment('unused-recent', $this->now - 10 * self::DAY);
        $this->addSegment('unused-old', $this->now - 200 * self::DAY);
        $this->addSegment('deleted-page-old', $this->now - 200 * self::DAY);
        $this->addSegment('missing-page-old', $this->now - 200 * self::DAY);
        $this->addUsage(1, 'used-old');
        $this->addUsage(2, 'deleted-page-old');
        $this->addUsage(3, 'missing-page-old');

        $result = $this->get(SegmentRepository::class)->cleanUp($this->now - 90 * self::DAY);

        self::assertSame(['pages' => 2, 'segments' => 3], $result);
        self::assertSame(['unused-recent', 'used-old'], $this->column('tx_deepl_segment', 'hash'));
        self::assertSame(['used-old'], $this->column('tx_deepl_segment_usage', 'hash'));
    }

    #[Test]
    public function statisticsSumUpBilledAndReusedCharactersPerLanguage(): void
    {
        $this->addSegment('a', $this->now, 'EN-GB', 10, 3);
        $this->addSegment('b', $this->now, 'EN-GB', 5, 0);
        $this->addSegment('c', $this->now, 'FR', 7, 1);

        self::assertSame([
            'EN-GB' => ['segments' => 2, 'characters' => 15, 'reused' => 30],
            'FR' => ['segments' => 1, 'characters' => 7, 'reused' => 7],
        ], $this->get(SegmentRepository::class)->statistics());
    }

    #[Test]
    public function theMemoryIsAvailableOnceItsTablesExist(): void
    {
        $repository = $this->get(SegmentRepository::class);
        self::assertTrue($repository->isAvailable());

        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->executeStatement('DROP TABLE tx_deepl_segment');

        self::assertFalse($repository->isAvailable());
    }

    private function addSegment(string $hash, int $lastUsed, string $targetLanguage = 'EN-GB', int $characters = 1, int $hits = 0): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->insert('tx_deepl_segment', [
            'hash' => $hash,
            'source_lang' => 'de',
            'target_lang' => $targetLanguage,
            'source_text' => $hash,
            'translation' => $hash,
            'characters' => $characters,
            'hits' => $hits,
            'crdate' => $lastUsed,
            'last_used' => $lastUsed,
        ]);
    }

    private function addUsage(int $pageUid, string $hash): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment_usage')->insert('tx_deepl_segment_usage', [
            'page_uid' => $pageUid,
            'target_lang' => 'EN-GB',
            'hash' => $hash,
        ]);
    }

    private function column(string $table, string $column): array
    {
        $values = $this->getConnectionPool()->getConnectionForTable($table)->select([$column], $table)->fetchFirstColumn();
        sort($values);
        return $values;
    }
}
