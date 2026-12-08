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
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\FakeDeepL;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\HtmlFixtureRenderer;

/**
 * The translation pipeline without translation memory: every text as it is, one request per job.
 */
final class DirectTranslationTest extends TranslationBehaviourTestCase
{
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
    public function aDamagedTranslationFallsBackToTheUntranslatedPage(): void
    {
        // DeepL may return markup the translated document can not be rebuilt from
        FakeDeepL::$translation = static fn (string $text): string => '<p>kaputt</p>';

        $response = $this->requestPage();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<h1>Willkommen</h1>', $this->body($response));

        FakeDeepL::reset();
        self::assertStringContainsString('<h1>EN(Willkommen)</h1>', $this->body($this->requestPage()), 'the damaged translation is not cached');
    }

    #[Test]
    public function aChangedPageKeepsItsTranslationUntilTheCacheIsCleared(): void
    {
        $this->requestPage();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = ['schön dich zu sehen' => 'schön, dich zu sehen'];

        $body = $this->body($this->requestPage());

        self::assertSame([], FakeDeepL::translateRequests(), 'without translation memory every change would cost the whole page');
        self::assertStringContainsString('EN(, schön dich zu sehen.)', $body);
    }
}
