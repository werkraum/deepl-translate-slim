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
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\SegmentsTranslatedEventCollector;

/**
 * The translation pipeline with translation memory: text blocks are translated once and reused.
 */
final class SegmentTranslationTest extends TranslationBehaviourTestCase
{
    protected array $testExtensionsToLoad = [
        'werkraum/deepl-translate-slim',
        'werkraum/deepl-translate',
        __DIR__ . '/../Fixtures/Extensions/segments_event_collector',
    ];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['EXTENSIONS']['wr_deepl_translate']['translationMemory'] = '1';
        parent::setUp();
        SegmentsTranslatedEventCollector::$events = [];
    }

    #[Test]
    public function dispatchesBilledAndReusedFigures(): void
    {
        $this->requestPage();

        self::assertCount(1, SegmentsTranslatedEventCollector::$events);
        $first = SegmentsTranslatedEventCollector::$events[0];
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment');
        self::assertSame(1, $first->pageId);
        self::assertSame('EN-GB', $first->targetLanguage);
        self::assertSame(0, $first->reusedSegments);
        self::assertSame(0, $first->reusedCharacters);
        self::assertGreaterThan(0, $first->billedSegments);
        self::assertSame((int)$connection->count('*', 'tx_deepl_segment', []), $first->billedSegments);
        self::assertSame((int)$connection->executeQuery('SELECT SUM(characters) FROM tx_deepl_segment')->fetchOne(), $first->billedCharacters);

        $this->flushPageTranslations();
        $this->requestPage();

        self::assertCount(2, SegmentsTranslatedEventCollector::$events);
        $second = SegmentsTranslatedEventCollector::$events[1];
        self::assertSame(0, $second->billedSegments);
        self::assertSame(0, $second->billedCharacters);
        self::assertSame($first->billedSegments, $second->reusedSegments);
        self::assertSame($first->billedCharacters, $second->reusedCharacters);
    }

    #[Test]
    public function countsEachSegmentOncePerPage(): void
    {
        $this->requestPage();
        $once = SegmentsTranslatedEventCollector::$events[0];
        SegmentsTranslatedEventCollector::$events = [];
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->truncate('tx_deepl_segment');
        $this->flushPageTranslations();
        HtmlFixtureRenderer::$replacements = ['<aside><p>Randnotiz</p></aside>' => '<aside><p>Randnotiz</p><p>Randnotiz</p></aside>'];

        $body = $this->body($this->requestPage());

        self::assertSame(2, substr_count($body, '<p>EN(Randnotiz)</p>'), 'the duplicate paragraph is really on the page');
        self::assertCount(1, SegmentsTranslatedEventCollector::$events);
        self::assertSame($once->billedSegments, SegmentsTranslatedEventCollector::$events[0]->billedSegments);
        self::assertSame($once->billedCharacters, SegmentsTranslatedEventCollector::$events[0]->billedCharacters);
    }

    #[Test]
    public function dispatchesBilledSegmentsBeforeIncompleteTranslation(): void
    {
        FakeDeepL::$quota = 1;

        $response = $this->requestPage();

        $requests = FakeDeepL::translateRequests();
        self::assertSame(200, $response->getStatusCode());
        self::assertGreaterThan(1, count($requests), 'the page needs more than one request');
        self::assertCount(1, SegmentsTranslatedEventCollector::$events);
        self::assertSame(count($requests[0]['texts']), SegmentsTranslatedEventCollector::$events[0]->billedSegments);
        self::assertSame(0, SegmentsTranslatedEventCollector::$events[0]->reusedSegments);
        self::assertStringContainsString('<p lang="de">', $this->body($response), 'the page is only partly translated');
    }

    #[Test]
    public function dispatchesNothingWithoutSegments(): void
    {
        HtmlFixtureRenderer::$replacements = [
            'Willkommen' => '', 'Hallo' => '', 'Welt' => '', ', schön dich zu sehen.' => '', 'mehr anzeigen' => '', 'weniger anzeigen' => '',
            'Randnotiz' => '', 'Impressum' => '', 'Werkraum' => '', 'Start' => '', 'Zur Startseite' => '', 'Testseite' => '',
        ];

        $this->requestPage();

        self::assertSame([], SegmentsTranslatedEventCollector::$events);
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

    #[Test]
    public function aChangedParagraphIsTranslatedWithoutClearingAnyCache(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];

        $body = $this->body($this->requestPage());

        self::assertSame(['Hallo <strong>Welt</strong>, schön, dich zu sehen.'], $this->sentTexts());
        self::assertStringContainsString('EN(, schön, dich zu sehen.)', $body);
    }

    #[Test]
    public function aChangedLinkIsServedWithoutClearingAnyCache(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = ['<a href="/" title="Zur Startseite">' => '<a href="/start" title="Zur Startseite">'];

        $body = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertStringContainsString('href="/start?deepl=EN-GB"', $body);
    }

    #[Test]
    public function markupThatChangesOnEveryRequestCostsNothing(): void
    {
        HtmlFixtureRenderer::$replacements = ['<meta charset="utf-8">' => '<meta charset="utf-8"><meta name="csrf-token" content="first">'];
        $this->requestPage();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = ['<meta charset="utf-8">' => '<meta charset="utf-8"><meta name="csrf-token" content="second">'];

        $body = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertStringContainsString('content="second"', $body);
    }

    #[Test]
    public function anUnchangedPageIsServedFromThePageCacheWithoutAskingTheMemory(): void
    {
        $this->requestPage();
        $hits = $this->segmentHits();

        $this->requestPage();

        self::assertSame($hits, $this->segmentHits());
    }

    #[Test]
    public function aTranslationCachedBeforeAnUpdateIsKeptAndChecksChangesFromThenOn(): void
    {
        $body = $this->body($this->requestPage());
        $cache = $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache');
        $identifiers = array_values($cache->getBackend()->findIdentifiersByTag('deeplPage_1_EN-GB'));
        self::assertCount(1, $identifiers);
        // an entry as written before the update: the translation alone, with its tags
        $cache->set($identifiers[0], $cache->get($identifiers[0])['translation'], ['deeplPageId_1', 'deeplPage_1_EN-GB', 'deepl_translations']);
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->truncate('tx_deepl_segment');
        FakeDeepL::reset();

        self::assertSame($body, $this->body($this->requestPage()));
        self::assertSame([], FakeDeepL::translateRequests(), 'the old entry is used');

        HtmlFixtureRenderer::$replacements = ['Randnotiz' => 'Randbemerkung'];
        self::assertStringContainsString('EN(Randbemerkung)', $this->body($this->requestPage()), 'a change is noticed');
        self::assertCount(1, $cache->getBackend()->findIdentifiersByTag('deeplPageId_1'), 'tags are kept');
    }

    #[Test]
    public function textSharedByPagesIsTranslatedAndStoredOnce(): void
    {
        HtmlFixtureRenderer::$replacements = ['<a href="/" title="Zur Startseite">Start</a>' => '<a href="/" class="active" title="Zur Startseite">Start</a>'];
        $this->requestPage();
        HtmlFixtureRenderer::$replacements = [];
        FakeDeepL::reset();

        // the second page has the same menu and texts, its menu item is not active
        $this->requestPage('deepl=EN-GB', 2);

        self::assertSame([], FakeDeepL::translateRequests());
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment');
        $segments = (int)$connection->count('*', 'tx_deepl_segment', []);
        self::assertSame($segments, (int)$connection->count('*', 'tx_deepl_segment_usage', ['page_uid' => 1]));
        self::assertSame($segments, (int)$connection->count('*', 'tx_deepl_segment_usage', ['page_uid' => 2]));
    }

    #[Test]
    public function withoutItsTablesThePageIsTranslatedAsBefore(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->executeStatement('DROP TABLE tx_deepl_segment');

        $response = $this->requestPage();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $this->body($response));
    }

    #[Test]
    public function aChangedParagraphStaysUntranslatedWhileTheQuotaIsExceeded(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        FakeDeepL::$quota = 0;
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];

        $response = $this->requestPage();
        $body = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<html lang="EN-GB" dir="ltr">', $body);
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $body);
        self::assertStringContainsString('<p lang="de">Hallo <strong>Welt</strong>, schön, dich zu sehen.</p>', $body, 'marked for screen readers');
    }

    #[Test]
    public function aPartlyTranslatedPageIsServedFromTheCacheWithoutAskingDeepLUntilTheRetryInterval(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        FakeDeepL::$quota = 0;
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];
        $partial = $this->body($this->requestPage());
        FakeDeepL::reset();
        $hits = $this->segmentHits();

        self::assertSame($partial, $this->body($this->requestPage()));
        self::assertSame([], FakeDeepL::translateRequests());
        self::assertSame($hits, $this->segmentHits(), 'served from the page cache');
    }

    #[Test]
    public function theMissingTextIsTranslatedAfterTheRetryInterval(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        FakeDeepL::$quota = 0;
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];
        $this->requestPage();
        FakeDeepL::reset();
        $this->letTheRetryIntervalPass();

        $body = $this->body($this->requestPage());

        self::assertSame(['Hallo <strong>Welt</strong>, schön, dich zu sehen.'], $this->sentTexts());
        self::assertStringContainsString('EN(Hallo) <strong>EN(Welt)</strong>EN(, schön, dich zu sehen.)', $body);
    }

    #[Test]
    public function translationsReceivedBeforeTheQuotaRanOutAreKept(): void
    {
        FakeDeepL::$quota = 1;
        $this->requestPage();
        $requests = FakeDeepL::translateRequests();
        self::assertGreaterThan(1, count($requests), 'the page needs more than one request');
        FakeDeepL::reset();
        $this->letTheRetryIntervalPass();

        $body = $this->body($this->requestPage());

        self::assertNotSame([], $this->sentTexts());
        self::assertSame([], array_values(array_intersect($requests[0]['texts'], $this->sentTexts())), 'what DeepL translated is not sent again');
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $body);
        self::assertStringContainsString('EN(Hallo) <strong>EN(Welt)</strong>EN(, schön dich zu sehen.)', $body);
    }

    /**
     * Moves the expiry of every cache entry of the translations one hour, the default
     * retry interval, into the past.
     */
    private function letTheRetryIntervalPass(): void
    {
        $this->getConnectionPool()->getConnectionForTable('cache_deepl_translate_cache')
            ->executeStatement('UPDATE cache_deepl_translate_cache SET expires = expires - 3601');
    }

    private function segmentHits(): int
    {
        return (int)$this->get(ConnectionPool::class)->getConnectionForTable('tx_deepl_segment')
            ->executeQuery('SELECT SUM(hits) FROM tx_deepl_segment')->fetchOne();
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
