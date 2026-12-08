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
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\FakeDeepL;
use Werkraum\DeeplTranslatePro\EventListener\UpdateDeeplTranslationParamsEventListener;

/**
 * Characterizes the translation pipeline as it is today, the extension points the
 * Pro extension uses included: split content, title attributes, glossary parameter
 * and reCAPTCHA. These tests have to keep passing when the way texts reach DeepL changes.
 */
final class TranslationMiddlewareTest extends AbstractTranslationTestCase
{
    #[Test]
    public function translatesThePageAndRestoresItsStructure(): void
    {
        $response = $this->requestPage();
        $body = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<html lang="EN-GB" dir="ltr">', $body);
        self::assertStringContainsString('<title>EN(Testseite)</title>', $body);
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $body);
        self::assertStringContainsString('<p>EN(Hallo) <strong>EN(Welt)</strong>EN(, schön dich zu sehen.)</p>', $body);
        self::assertStringContainsString('<aside><p>EN(Randnotiz)</p></aside>', $body);
        self::assertStringContainsString('<footer><p>EN(Impressum)</p></footer>', $body);
    }

    #[Test]
    public function stylesheetsAndScriptsAreTakenFromTheUntranslatedPage(): void
    {
        $body = $this->body($this->requestPage());

        self::assertSame(1, substr_count($body, '<link rel="stylesheet" href="/style.css">'));
        self::assertSame(1, substr_count($body, '<script src="/app.js"></script>'));
        self::assertStringContainsString('<script>var  greeting = "Hallo";</script>', $body);
    }

    #[Test]
    public function internalLinksKeepTheTargetLanguage(): void
    {
        $body = $this->body($this->requestPage());

        self::assertStringContainsString('<a class="logo" href="/?deepl=EN-GB">', $body);
        self::assertStringContainsString('<nav><a href="/?deepl=EN-GB" title="EN(Zur Startseite)">EN(Start)</a></nav>', $body);
    }

    #[Test]
    public function splitContentOfProSendsEachConfiguredRegionAsItsOwnRequest(): void
    {
        $this->requestPage();
        $requests = FakeDeepL::translateRequests();

        self::assertCount(5, $requests);
        self::assertSame(['Zur Startseite'], $requests[0]['texts'], 'title attributes first, in one request');
        self::assertStringStartsWith('<header>', $requests[1]['texts'][0]);
        self::assertStringStartsWith('<main>', $requests[2]['texts'][0]);
        self::assertStringStartsWith('<footer>', $requests[3]['texts'][0]);
        $rest = $requests[4]['texts'][0];
        self::assertStringStartsWith('<!DOCTYPE html>', $rest);
        self::assertStringContainsString('<split>0</split> <split>1</split> <aside><p>Randnotiz</p></aside> <split>2</split>', $rest);
    }

    #[Test]
    public function titleAttributesOfProAreSentAsPlaceholdersAndRestored(): void
    {
        $body = $this->body($this->requestPage());
        $requests = FakeDeepL::translateRequests();

        self::assertStringContainsString('<a href="/" title="0">Start</a>', $requests[1]['texts'][0]);
        self::assertStringContainsString('title="EN(Zur Startseite)"', $body);
    }

    #[Test]
    public function glossaryOfProReachesEveryTranslateRequest(): void
    {
        UpdateDeeplTranslationParamsEventListener::$cache['de']['EN-GB'] = 'glossary-4711';

        $this->requestPage();
        $requests = FakeDeepL::translateRequests();

        self::assertNotEmpty($requests);
        foreach ($requests as $request) {
            self::assertSame('glossary-4711', $request['params']['glossary_id'] ?? null);
            self::assertSame('de', $request['params']['source_lang']);
            self::assertSame('EN-GB', $request['params']['target_lang']);
        }
    }

    #[Test]
    public function excludedElementsAndSvgsAreNeitherSentNorChanged(): void
    {
        $body = $this->body($this->requestPage());
        $sent = implode("\n", array_merge(...array_column(FakeDeepL::translateRequests(), 'texts')));

        self::assertStringNotContainsString('Nicht übersetzen', $sent);
        self::assertStringNotContainsString('<svg', $sent);
        self::assertStringContainsString('<div id="c12" class="frame notranslate"><p>Nicht übersetzen</p></div>', $body);
        self::assertStringContainsString('<svg viewbox="0 0 10 10"><title>Logo</title><path d="M0 0h10v10z"></path></svg> <span>EN(Werkraum)</span></a>', $body);
    }

    #[Test]
    public function adjacentInlineElementsStaySeparate(): void
    {
        $body = $this->body($this->requestPage());

        self::assertStringContainsString('<span class="more">EN(mehr anzeigen)</span> <span class="less">EN(weniger anzeigen)</span>', $body);
    }

    #[Test]
    public function whitespaceIsCollapsedBeforeItIsBilled(): void
    {
        $this->requestPage();

        foreach (FakeDeepL::translateRequests() as $request) {
            foreach ($request['texts'] as $text) {
                $withoutScripts = (string)preg_replace('#<script\b.*?</script>#s', '<script></script>', $text);
                self::assertDoesNotMatchRegularExpression('/\s{2,}|\n/', $withoutScripts);
            }
        }
    }

    #[Test]
    public function aTranslatedPageIsServedFromCacheWithoutCallingDeepL(): void
    {
        $first = $this->body($this->requestPage());
        FakeDeepL::reset();

        $second = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertSame($first, $second);
    }

    #[Test]
    public function recaptchaOfProRedirectsEvenWhenTheTranslationIsCached(): void
    {
        $this->requestPage();
        $this->writeSiteConfiguration(['deepl_recaptcha' => true]);
        FakeDeepL::reset();

        $response = $this->requestPage();

        self::assertSame(302, $response->getStatusCode());
        $location = $response->getHeaderLine('Location');
        self::assertStringStartsWith('https://website.local/captcha?redirect_url=', $location);
        self::assertStringContainsString(rawurlencode('deepl=EN-GB'), $location);
        self::assertSame([], FakeDeepL::$requests);
    }

    #[Test]
    public function aLanguageThatIsNotAllowedIsNotTranslated(): void
    {
        $body = $this->body($this->requestPage('deepl=IT'));

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertStringContainsString('<h1>Willkommen</h1>', $body);
    }

    #[Test]
    public function botsGetTheUntranslatedPage(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        $body = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests());
        self::assertStringContainsString('<h1>Willkommen</h1>', $body);
    }

    #[Test]
    public function aQueryArgumentThatChangesThePageGetsItsOwnTranslation(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=1&page=2');

        $response = $this->requestPage('deepl=EN-GB&page=2&cHash=' . $cacheHash);

        self::assertSame(200, $response->getStatusCode());
        self::assertNotSame([], FakeDeepL::translateRequests(), 'page=2 must not be served the translation of page=1');
    }

    #[Test]
    public function queryArgumentsExcludedFromTheCacheHashShareTheTranslation(): void
    {
        $this->requestPage();
        FakeDeepL::reset();

        $response = $this->requestPage('deepl=EN-GB&utm_source=newsletter&gclid=abc');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], FakeDeepL::translateRequests());
    }

    #[Test]
    public function argumentOrderDoesNotSplitTheCache(): void
    {
        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=1&a=1&b=2');
        $this->requestPage('deepl=EN-GB&a=1&b=2&cHash=' . $cacheHash);
        FakeDeepL::reset();

        $this->requestPage('b=2&cHash=' . $cacheHash . '&a=1&deepl=EN-GB');

        self::assertSame([], FakeDeepL::translateRequests());
    }
}
