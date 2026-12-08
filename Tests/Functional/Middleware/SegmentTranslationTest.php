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
use TYPO3\CMS\Core\Database\ConnectionPool;
use Werkraum\DeeplTranslatePro\EventListener\UpdateDeeplTranslationParamsEventListener;
use Werkraum\DeeplTranslate\Cache\DeeplCacheManager;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\FakeDeepL;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\HtmlFixtureRenderer;

/**
 * The translation pipeline with translation memory: text blocks are translated once and reused.
 */
final class SegmentTranslationTest extends TranslationBehaviourTestCase
{
    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['EXTENSIONS']['wr_deepl_translate']['translationMemory'] = '1';
        parent::setUp();
    }

    #[Test]
    public function allMissingTextBlocksOfAPageAreSentInOneRequest(): void
    {
        $this->requestPage();

        $requests = FakeDeepL::translateRequests();
        $contexts = array_map(static fn (array $request): string => $request['params']['context'] ?? '', $requests);
        self::assertSame(count(array_unique($contexts)), count($requests), 'one request per context');
        self::assertContains('Hallo <strong>Welt</strong>, schön dich zu sehen.', $this->sentTexts());
    }

    #[Test]
    public function onlyTextIsSentNeverMarkupThatDeepLDoesNotTranslate(): void
    {
        $this->requestPage();

        foreach ($this->sentTexts() as $text) {
            self::assertMatchesRegularExpression('/\p{L}/u', strip_tags($text), 'every segment has text');
            self::assertStringNotContainsString('<split>', $text, 'split placeholders of Pro stay local');
            self::assertStringNotContainsString('<svg', $text);
            self::assertStringNotContainsString('href=', $text, 'attributes stay local');
            self::assertStringNotContainsString('Nicht übersetzen', $text, 'excluded elements stay local');
        }
    }

    #[Test]
    public function translationsAreReusedWhenThePageCacheIsCleared(): void
    {
        $first = $this->body($this->requestPage());
        $this->flushPageTranslations();
        FakeDeepL::reset();

        $second = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertSame($first, $second);
    }

    #[Test]
    public function aChangedParagraphIsTheOnlyTextSentAgain(): void
    {
        $this->requestPage();
        $this->flushPageTranslations();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];

        $body = $this->body($this->requestPage());

        self::assertSame(['Hallo <strong>Welt</strong>, schön, dich zu sehen.'], $this->sentTexts());
        self::assertStringContainsString('EN(Hallo) <strong>EN(Welt)</strong>EN(, schön, dich zu sehen.)', $body);
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $body);
    }

    #[Test]
    public function theHeadingOfAContentElementIsSentAsContext(): void
    {
        $this->requestPage();

        foreach (FakeDeepL::translateRequests() as $request) {
            if (in_array('Hallo <strong>Welt</strong>, schön dich zu sehen.', $request['texts'], true)) {
                self::assertSame('Willkommen', $request['params']['context'] ?? null);
                self::assertNotContains('Willkommen', $request['texts'], 'the context itself is not billed again in that request');
                return;
            }
        }
        self::fail('paragraph of c11 was not sent');
    }

    #[Test]
    public function aNewGlossaryTranslatesEverythingAgain(): void
    {
        $this->requestPage();
        $this->flushPageTranslations();
        FakeDeepL::reset();
        UpdateDeeplTranslationParamsEventListener::$cache['de']['EN-GB'] = 'glossary-4712';

        $this->requestPage();

        self::assertNotSame([], FakeDeepL::translateRequests());
        foreach (FakeDeepL::translateRequests() as $request) {
            self::assertSame('glossary-4712', $request['params']['glossary_id'] ?? null);
        }
    }

    #[Test]
    public function anotherTargetLanguageIsTranslatedSeparately(): void
    {
        $this->requestPage();
        FakeDeepL::reset();

        $this->requestPage('deepl=FR');

        self::assertNotSame([], FakeDeepL::translateRequests());
        self::assertSame('FR', FakeDeepL::translateRequests()[0]['params']['target_lang'] ?? null);
    }

    #[Test]
    public function theTextBlocksOfAPageAreRecordedWithTheirContentElement(): void
    {
        $this->requestPage();

        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('tx_deepl_segment_usage')
            ->select(['content_uid'], 'tx_deepl_segment_usage', ['page_uid' => 1, 'target_lang' => 'EN-GB'])
            ->fetchFirstColumn();
        self::assertContains(11, array_map('intval', $rows));
        self::assertContains(0, array_map('intval', $rows), 'text outside of content elements');
    }

    /**
     * Clears the translated pages only, as an editor saving a record does.
     */
    private function flushPageTranslations(): void
    {
        $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache')->flush();
    }

    /**
     * @return list<string>
     */
    private function sentTexts(): array
    {
        return array_merge([], ...array_column(FakeDeepL::translateRequests(), 'texts'));
    }
}
