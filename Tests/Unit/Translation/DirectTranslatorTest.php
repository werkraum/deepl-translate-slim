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
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Werkraum\DeeplTranslate\DeepL\DeepL;
use Werkraum\DeeplTranslate\Translation\DirectTranslator;
use Werkraum\DeeplTranslate\Translation\Event\SegmentsTranslatedEvent;
use Werkraum\DeeplTranslate\Translation\TranslationJob;
use Werkraum\DeeplTranslate\Translation\TranslationParameters;
use Werkraum\DeeplTranslate\Translation\TranslationScope;

final class DirectTranslatorTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function billsNonStringTextsWithoutTypeError(): void
    {
        $deepL = new class () extends DeepL {
            public function __construct() {}

            public function __destruct() {}

            public function translate(
                $text,
                string $sourceLang = 'en',
                string $targetLang = 'de',
                string $tagHandling = 'xml',
                string $ignoreTags = 'script,style,img,audio,video',
                string $formality = 'default',
                string $splitSentences = 'nonewlines',
                int $preserveFormatting = 0,
                string $nonSplittingTags = '',
                int $outlineDetection = 1,
                string $splittingTags = '',
                string $glossaryId = '',
                string $tagHandlingVersion = 'v1',
                string $context = ''
            ): array {
                return array_map(static fn($t): array => ['text' => (string)$t], (array)$text);
            }
        };
        GeneralUtility::setSingletonInstance(DeepL::class, $deepL);

        $events = [];
        $dispatcher = new class ($events) implements EventDispatcherInterface {
            public function __construct(private array &$events) {}

            public function dispatch(object $event): object
            {
                $this->events[] = $event;
                return $event;
            }
        };

        $results = (new DirectTranslator($dispatcher))->translate(
            ['job' => new TranslationJob([123, 'ab'])],
            new TranslationParameters('EN', 'DE'),
            new TranslationScope(7),
        );

        self::assertSame(['job' => ['123', 'ab']], $results);
        self::assertCount(1, $events);
        self::assertInstanceOf(SegmentsTranslatedEvent::class, $events[0]);
        self::assertSame(2, $events[0]->billedSegments);
        self::assertSame(5, $events[0]->billedCharacters);
    }
}
