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
}
