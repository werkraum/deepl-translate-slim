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
 * Golden master of the rendered demo page (deepl.werkraum.net, Pro configuration).
 *
 * The snapshots hold what the pipeline produces today: the translated document and
 * every text sent to DeepL with its billed length. A change to either is a change
 * in behaviour or in cost and has to be reviewed. Rewrite the snapshots with
 * UPDATE_SNAPSHOTS=1 after such a review.
 */
final class DemoPageSnapshotTest extends AbstractTranslationTestCase
{
    private const SNAPSHOTS = __DIR__ . '/../Fixtures/Snapshots/';

    protected function fixtureConstants(): string
    {
        return 'home.constants.typoscript';
    }

    #[Test]
    public function translatedDemoPageMatchesSnapshot(): void
    {
        $body = $this->body($this->requestPage());

        $this->assertSnapshot('home.EN-GB.html', $body);
    }

    #[Test]
    public function textsSentToDeepLMatchSnapshot(): void
    {
        $this->requestPage();

        $sent = [];
        $billed = 0;
        foreach (FakeDeepL::translateRequests() as $index => $request) {
            foreach ($request['texts'] as $text) {
                $text = self::decodeNonAsciiEntities($text);
                $length = mb_strlen(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
                $billed += $length;
                $sent[] = sprintf("### request %d, %d characters\n%s", $index, $length, $text);
            }
        }
        $sent[] = sprintf('### billed characters (text without tags): %d', $billed);

        $this->assertSnapshot('home.EN-GB.requests.txt', implode("\n", $sent) . "\n");
    }

    private function assertSnapshot(string $name, string $actual): void
    {
        $file = self::SNAPSHOTS . $name;
        if (getenv('UPDATE_SNAPSHOTS')) {
            if (!is_dir(self::SNAPSHOTS)) {
                mkdir(self::SNAPSHOTS, 0777, true);
            }
            file_put_contents($file, $actual);
        }
        self::assertFileExists($file, 'Snapshot missing, create it with UPDATE_SNAPSHOTS=1');
        self::assertSame(file_get_contents($file), $actual);
    }
}
