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
class DemoPageSnapshotTest extends AbstractTranslationTestCase
{
    protected const SNAPSHOT_PREFIX = 'home.EN-GB';
    private const SNAPSHOTS = __DIR__ . '/../Fixtures/Snapshots/';

    protected function fixtureConstants(): string
    {
        return 'home.constants.typoscript';
    }

    #[Test]
    public function translatedDemoPageMatchesSnapshot(): void
    {
        $body = $this->body($this->requestPage());

        $this->assertSnapshot(static::SNAPSHOT_PREFIX . '.html', $body, self::reserialize(...));
    }

    #[Test]
    public function textsSentToDeepLMatchSnapshot(): void
    {
        $this->requestPage();

        $sent = [];
        foreach (FakeDeepL::translateRequests() as $index => $request) {
            foreach ($request['texts'] as $text) {
                $text = self::normalizeSerialization($text);
                $sent[] = sprintf("### request %d, %d characters\n%s", $index, self::billedLength($text), $text);
            }
        }
        $sent[] = sprintf('### billed characters (text without tags): %d', self::billedCharacters());

        $this->assertSnapshot(static::SNAPSHOT_PREFIX . '.requests.txt', implode("\n", $sent) . "\n", self::reserializeTexts(...));
    }

    /**
     * DeepL bills the text including whitespace, tags are free.
     */
    protected static function billedLength(string $text): int
    {
        return mb_strlen(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
    }

    protected static function billedCharacters(): int
    {
        $billed = 0;
        foreach (FakeDeepL::translateRequests() as $request) {
            foreach ($request['texts'] as $text) {
                $billed += self::billedLength(self::normalizeSerialization($text));
            }
        }
        return $billed;
    }

    /**
     * Snapshots are written by the libxml of one machine and compared on another.
     * Both sides are parsed and serialized again by the libxml at hand before they
     * are compared, so a different serialization of the same markup is no change.
     */
    private static function reserialize(string $html): string
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        return self::normalizeSerialization((string)$document->saveHTML());
    }

    private static function reserializeTexts(string $snapshot): string
    {
        $parts = preg_split('/^(### .*)$/m', $snapshot, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0 && trim($part) !== '') {
                $parts[$index] = "\n" . self::reserialize(trim($part, "\n")) . "\n";
            }
        }
        return implode('', $parts);
    }

    protected function assertSnapshot(string $name, string $actual, callable $canonicalize): void
    {
        $file = self::SNAPSHOTS . $name;
        if (getenv('UPDATE_SNAPSHOTS')) {
            if (!is_dir(self::SNAPSHOTS)) {
                mkdir(self::SNAPSHOTS, 0777, true);
            }
            file_put_contents($file, $actual);
        }
        self::assertFileExists($file, 'Snapshot missing, create it with UPDATE_SNAPSHOTS=1');
        $expected = $canonicalize((string)file_get_contents($file));
        $actual = $canonicalize($actual);
        if ($expected !== $actual) {
            $offset = strspn($expected ^ $actual, "\0");
            self::fail(sprintf(
                "Snapshot %s differs at byte %d.\nexpected: %s\nactual:   %s",
                $name,
                $offset,
                json_encode(substr($expected, max(0, $offset - 120), 240)),
                json_encode(substr($actual, max(0, $offset - 120), 240))
            ));
        }
        self::assertSame($expected, $actual);
    }
}
