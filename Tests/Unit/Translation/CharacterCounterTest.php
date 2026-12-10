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
}
