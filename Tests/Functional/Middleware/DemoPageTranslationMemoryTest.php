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

namespace Werkraum\DeeplTranslate\Tests\Functional\Middleware;

use PHPUnit\Framework\Attributes\Test;
use Werkraum\DeeplTranslate\Cache\DeeplCacheManager;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\FakeDeepL;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\HtmlFixtureRenderer;

/**
 * Golden master of the demo page with translation memory, and what it costs:
 * the first translation, the same page again after its cache was cleared,
 * and after an editor changed one paragraph.
 */
final class DemoPageTranslationMemoryTest extends DemoPageSnapshotTest
{
    protected const SNAPSHOT_PREFIX = 'home.EN-GB.memory';

    private const CHANGED_PARAGRAPH = 'Die Übersetzungsgenauigkeit und Geschwindigkeit machen DeepL';

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['EXTENSIONS']['wr_deepl_translate']['translationMemory'] = '1';
        parent::setUp();
    }

    #[Test]
    public function costsMatchSnapshot(): void
    {
        $this->requestPage();
        $first = self::billedCharacters();

        $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache')->flush();
        FakeDeepL::reset();
        $this->requestPage();
        $cacheCleared = self::billedCharacters();

        $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache')->flush();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = [self::CHANGED_PARAGRAPH => 'Die hohe Genauigkeit und Geschwindigkeit machen DeepL'];
        $body = $this->body($this->requestPage());
        $paragraphChanged = self::billedCharacters();

        self::assertSame(0, $cacheCleared);
        self::assertCount(1, FakeDeepL::translateRequests()[0]['texts'] ?? [], 'only the changed paragraph');
        self::assertStringContainsString('EN(DeepL ist ein leistungsstarker', $body);
        $this->assertSnapshot(static::SNAPSHOT_PREFIX . '.costs.txt', sprintf(
            "first translation: %d\nafter clearing the page cache: %d\nafter changing one paragraph: %d\n",
            $first,
            $cacheCleared,
            $paragraphChanged
        ), static fn (string $snapshot): string => $snapshot);
    }
}
