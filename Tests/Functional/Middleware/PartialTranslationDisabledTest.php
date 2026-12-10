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
 * Translation memory without partial translation: a page DeepL could not translate
 * completely is served in the source language, as before partial translation existed.
 */
final class PartialTranslationDisabledTest extends AbstractTranslationTestCase
{
    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['EXTENSIONS']['wr_deepl_translate']['translationMemory'] = '1';
        $this->configurationToUseInTestInstance['EXTENSIONS']['wr_deepl_translate']['partialTranslation'] = '0';
        parent::setUp();
    }

    #[Test]
    public function thePageStaysUntranslatedWhileTheQuotaIsExceeded(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        FakeDeepL::$quota = 0;
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];

        $response = $this->requestPage();
        $body = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<h1>Willkommen</h1>', $body);
        self::assertStringNotContainsString('EN(', $body);
    }

    #[Test]
    public function translationsReceivedBeforeTheQuotaRanOutAreKept(): void
    {
        FakeDeepL::$quota = 1;
        $this->requestPage();
        $requests = FakeDeepL::translateRequests();
        FakeDeepL::reset();
        // clearing the translations asks DeepL again at once
        $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache')->flush();

        $body = $this->body($this->requestPage());

        self::assertSame([], array_values(array_intersect($requests[0]['texts'], array_merge([], ...array_column(FakeDeepL::translateRequests(), 'texts')))));
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $body);
    }
}
