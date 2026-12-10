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

namespace Werkraum\DeeplTranslate\Tests\Unit\Translation\Segment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\DeeplTranslate\Translation\Segment\HtmlSegmenter;
use Werkraum\DeeplTranslate\Translation\Segment\Segment;

final class HtmlSegmenterTest extends UnitTestCase
{
    public static function segmentationDataProvider(): array
    {
        return [
            'paragraph with inline markup is one segment' => [
                '<p>Hallo <strong>Welt</strong>, schön.</p>',
                ['Hallo <strong>Welt</strong>, schön.'],
            ],
            'attributes become placeholders' => [
                '<p>Gehe <a href="/x" class="y">hier</a> hin</p>',
                ['Gehe <a i="1">hier</a> hin'],
            ],
            'translate, lang and dir stay' => [
                '<p><span class="k" lang="en" translate="no">Brand</span> Text</p>',
                ['<span i="1" lang="en" translate="no">Brand</span> Text'],
            ],
            'block elements separate segments' => [
                '<div><h1>Titel</h1><p>Text</p><ul><li>Eins</li><li>Zwei</li></ul></div>',
                ['Titel', 'Text', 'Eins', 'Zwei'],
            ],
            'text directly in a div' => [
                '<div>Rest <span>außen</span></div>',
                ['Rest <span>außen</span>'],
            ],
            'runs without letters are no segment' => [
                '<split>0</split><p> © 2026 </p><excludedsvg>1</excludedsvg>',
                [],
            ],
            'script, style and svg are never segmented' => [
                '<p>A</p><script>var a = "<p>B</p>";</script><style>p:after{content:"C"}</style><svg><title>Logo</title></svg>',
                ['A'],
            ],
            'ignored tags of the configuration are opaque' => [
                '<video><track label="Deutsch">Kein Video</video><p>Text</p>',
                ['Text'],
            ],
            'an inline element around a block is no segment boundary of its own' => [
                '<a href="/"><div>Karte</div> mehr</a>',
                ['Karte', 'mehr'],
            ],
            'whitespace is collapsed inside and kept around a segment' => [
                "<p>\n  Hallo\n  Welt\n</p>",
                ['Hallo Welt'],
            ],
            'whitespace in pre is kept' => [
                "<pre>a  b\n c</pre>",
                ["a  b\n c"],
            ],
            'comments separate segments' => [
                '<p>A<!-- x -->B</p>',
                ['A', 'B'],
            ],
            'line breaks stay inside' => [
                '<p>Zeile<br/>zwei<br>drei</p>',
                ['Zeile<br/>zwei<br>drei'],
            ],
            'plain text is one segment' => [
                'Zur Startseite',
                ['Zur Startseite'],
            ],
            'inline title attribute placeholders of Pro are restored untouched' => [
                '<nav><a href="/" title="0">Start</a></nav>',
                ['<a i="1">Start</a>'],
            ],
        ];
    }

    #[Test]
    #[DataProvider('segmentationDataProvider')]
    public function segmentsHtml(string $html, array $expectedSources): void
    {
        $segmented = (new HtmlSegmenter())->segment($html, ['script', 'style', 'img', 'audio', 'video']);

        self::assertSame($expectedSources, \array_map(static fn (Segment $segment): string => $segment->source, $segmented->segments));
    }

    #[Test]
    #[DataProvider('segmentationDataProvider')]
    public function renderingTheSourcesAgainGivesTheOriginal(string $html, array $expectedSources): void
    {
        $segmented = (new HtmlSegmenter())->segment($html, ['video']);
        $identity = \array_map(static fn (Segment $segment): string => $segment->source, $segmented->segments);

        // only whitespace inside a segment changes, it is collapsed before it is sent
        $expected = $html === "<p>\n  Hallo\n  Welt\n</p>" ? "<p>\n  Hallo Welt\n</p>" : $html;
        self::assertSame($expected, $segmented->render($identity));
    }

    #[Test]
    public function translationsReplaceSegmentsAndGetTheirAttributesBack(): void
    {
        $segmented = (new HtmlSegmenter())->segment('<main><p> Gehe <a href="/x" class="y">hier</a> hin </p><p>Zwei</p></main>');

        $result = $segmented->render([0 => '<a i="1">There</a> you go', 1 => 'Two']);

        self::assertSame('<main><p> <a href="/x" class="y">There</a> you go </p><p>Two</p></main>', $result);
    }

    #[Test]
    public function aSegmentWithoutTranslationStaysAsItWas(): void
    {
        $segmented = (new HtmlSegmenter())->segment('<p>Eins</p><p>Zwei</p>');

        self::assertSame('<p>One</p><p>Zwei</p>', $segmented->render([0 => 'One']));
    }

    public static function untranslatedLanguageDataProvider(): array
    {
        return [
            'an element holding the whole segment gets the language' => [
                '<p class="x">Hallo <strong>Welt</strong></p>',
                '<p class="x" lang="de">Hallo <strong>Welt</strong></p>',
            ],
            'whitespace around the segment belongs to the element' => [
                "<li>\n  Eins\n</li>",
                "<li lang=\"de\">\n  Eins\n</li>",
            ],
            'a language of the element is replaced' => [
                '<h2 lang="en" id="c1">Titel</h2>',
                '<h2 lang="de" id="c1">Titel</h2>',
            ],
            'the title gets the attribute, never markup' => [
                '<head><title>Testseite</title></head>',
                '<head><title lang="de">Testseite</title></head>',
            ],
            'text beside a block element is wrapped in a span' => [
                '<div>Rest <span>außen</span><p>Eins</p></div>',
                '<div><span lang="de">Rest <span>außen</span></span><p lang="de">Eins</p></div>',
            ],
            'text without an element around it stays as it is, it may be an attribute value' => [
                'Zur Startseite',
                'Zur Startseite',
            ],
            'an option is not wrapped' => [
                '<select><option value="1">Eins</option>, <b>x</b> und Text</select>',
                '<select><option value="1" lang="de">Eins</option>, <b>x</b> und Text</select>',
            ],
        ];
    }

    #[Test]
    #[DataProvider('untranslatedLanguageDataProvider')]
    public function aSegmentWithoutTranslationIsMarkedWithTheSourceLanguage(string $html, string $expected): void
    {
        self::assertSame($expected, (new HtmlSegmenter())->segment($html)->render([], 'de'));
    }

    #[Test]
    public function aTranslatedSegmentIsNotMarked(): void
    {
        $segmented = (new HtmlSegmenter())->segment('<p>Eins</p><p>Zwei</p>');

        self::assertSame('<p>One</p><p lang="de">Zwei</p>', $segmented->render([0 => 'One'], 'de'));
    }

    #[Test]
    public function segmentsKnowTheirContentElementAndItsHeading(): void
    {
        $segmented = (new HtmlSegmenter())->segment(
            '<div id="c11" class="frame"><h2>Über uns</h2><p>Wir sind</p></div><div id="c12"><p>Anderes</p></div><p>Außen</p>'
        );

        $segments = $segmented->segments;
        self::assertSame([11, 11, 12, 0], \array_map(static fn (Segment $s): int => $s->contentUid, $segments));
        self::assertSame(['', 'Über uns', '', ''], \array_map(static fn (Segment $s): string => $s->context, $segments));
    }
}
