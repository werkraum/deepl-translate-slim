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

namespace Werkraum\DeeplTranslate\Translation;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Werkraum\DeeplTranslate\DeepL\DeepL;
use Werkraum\DeeplTranslate\Translation\Event\SegmentsTranslatedEvent;

/**
 * Sends every text to DeepL as it is: one request per job, or one per text where
 * the job asks for separate requests. The behaviour before the translation memory.
 */
final class DirectTranslator implements TranslatorInterface
{
    public function __construct(private readonly EventDispatcherInterface $eventDispatcher) {}

    public function translate(array $jobs, TranslationParameters $parameters, TranslationScope $scope): array
    {
        $deepL = GeneralUtility::makeInstance(DeepL::class);
        $ignoredTags = GeneralUtility::trimExplode(',', $parameters->ignoreTags, true);
        $now = \time();
        $billedSegments = 0;
        $billedCharacters = 0;
        $results = [];
        try {
            foreach ($jobs as $jobKey => $job) {
                $translations = [];
                if ($job->separateRequests) {
                    foreach ($job->texts as $text) {
                        $translation = $this->request($deepL, $text, $parameters);
                        $translations[] = $translation[0]['text'] ?? '';
                        $this->bill([$text], $ignoredTags, $billedSegments, $billedCharacters);
                    }
                } else {
                    $translations = \array_map(
                        static fn (array $translation): string => $translation['text'],
                        $this->request($deepL, $job->texts, $parameters)
                    );
                    $this->bill($job->texts, $ignoredTags, $billedSegments, $billedCharacters);
                }
                $results[$jobKey] = $translations;
            }
        } finally {
            if ($billedSegments > 0) {
                $this->eventDispatcher->dispatch(new SegmentsTranslatedEvent(
                    $scope->pageId,
                    $parameters->sourceLanguage,
                    $parameters->targetLanguage,
                    $billedSegments,
                    $billedCharacters,
                    0,
                    0,
                    $now,
                ));
            }
        }
        return $results;
    }

    /**
     * Counted per answered request, so that what DeepL billed before a later request fails is not lost.
     *
     * @param array<array-key, string> $texts
     * @param list<string> $ignoredTags
     */
    private function bill(array $texts, array $ignoredTags, int &$segments, int &$characters): void
    {
        $segments += \count($texts);
        foreach ($texts as $text) {
            $characters += CharacterCounter::count((string)$text, $ignoredTags);
        }
    }

    /**
     * @param string|array<array-key, string> $text
     * @return array<int, array{text: string}>
     */
    private function request(DeepL $deepL, string|array $text, TranslationParameters $parameters): array
    {
        return $deepL->translate(
            $text,
            $parameters->sourceLanguage,
            $parameters->targetLanguage,
            $parameters->tagHandling,
            $parameters->ignoreTags,
            $parameters->formality,
            $parameters->splitSentences,
            $parameters->preserveFormatting,
            $parameters->nonSplittingTags,
            $parameters->outlineDetection,
            $parameters->splittingTags,
            $parameters->glossaryId,
            $parameters->tagHandlingVersion,
        );
    }
}
