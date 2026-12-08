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

namespace Werkraum\DeeplTranslate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\DeeplTranslate\StringUtility;

final class StringUtilityTest extends UnitTestCase
{
    public static function collapseWhitespaceDataProvider(): array
    {
        return [
            'indentation inside a text node becomes one space' => [
                "<p>\n    Hallo\n    Welt\n</p>",
                '<p> Hallo Welt </p>',
            ],
            'whitespace between tags is kept as one space' => [
                "<span>mehr</span>\n\t<span>weniger</span>",
                '<span>mehr</span> <span>weniger</span>',
            ],
            'attribute values stay untouched' => [
                "<a title=\"zwei  Leerzeichen\n\">x</a>",
                "<a title=\"zwei  Leerzeichen\n\">x</a>",
            ],
            'pre keeps its whitespace' => [
                "<pre>a\n    b</pre>",
                "<pre>a\n    b</pre>",
            ],
            'textarea, script and style keep their whitespace' => [
                "<textarea>a\n  b</textarea><script>var  a;\n</script><style>a  {}</style>",
                "<textarea>a\n  b</textarea><script>var  a;\n</script><style>a  {}</style>",
            ],
            'comments stay untouched' => [
                "<!--  a\n  b  --><p>x</p>",
                "<!--  a\n  b  --><p>x</p>",
            ],
            'leading and trailing whitespace is trimmed' => [
                "\n  <p>x</p>\n",
                '<p>x</p>',
            ],
            'non-breaking space is not whitespace' => [
                "<p>a\u{00A0}\u{00A0}b</p>",
                "<p>a\u{00A0}\u{00A0}b</p>",
            ],
        ];
    }

    #[Test]
    #[DataProvider('collapseWhitespaceDataProvider')]
    public function collapseWhitespaceReducesBilledWhitespaceInTextOnly(string $input, string $expected): void
    {
        self::assertSame($expected, StringUtility::collapseWhitespace($input));
    }
}
