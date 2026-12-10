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

namespace Werkraum\DeeplTranslate\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\DeeplTranslate\Translation\CharacterCounter;

final class CharacterCounterTest extends UnitTestCase
{
    #[Test]
    public function countsTextWithoutTagsAndWithDecodedEntities(): void
    {
        self::assertSame(12, CharacterCounter::count('<p>Grüße &amp; mehr</p>'));
    }

    #[Test]
    public function dropsIgnoredElementsIncludingTheirContent(): void
    {
        self::assertSame(1, CharacterCounter::count('<p>a</p><script>var x=1;</script><style>p{}</style>', ['script', 'style']));
    }

    #[Test]
    public function keepsTheContentOfElementsThatAreNotIgnored(): void
    {
        self::assertSame(2, CharacterCounter::count('<p>a</p><script>x</script>'));
    }

    #[Test]
    public function countsTheUnmodifiedTextWhenPcreGivesUp(): void
    {
        $backtrackLimit = \ini_get('pcre.backtrack_limit');
        $jit = \ini_get('pcre.jit');
        \ini_set('pcre.jit', '0');
        \ini_set('pcre.backtrack_limit', '10');
        try {
            $html = '<script>' . \str_repeat('x', 1000) . '</script>';
            \preg_match('#<(script)\b[^>]*>.*?</\1\s*>#is', $html);
            self::assertSame(\PREG_BACKTRACK_LIMIT_ERROR, \preg_last_error(), 'the limit is hit, otherwise this test proves nothing');

            self::assertSame(1000, CharacterCounter::count($html, ['script']));
        } finally {
            \ini_set('pcre.backtrack_limit', (string)$backtrackLimit);
            \ini_set('pcre.jit', (string)$jit);
        }
    }
}
