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

use TYPO3\CMS\Core\Utility\GeneralUtility;
use Werkraum\DeeplTranslate\DeepL\DeepL;

/**
 * Sends every text to DeepL as it is: one request per job, or one per text where
 * the job asks for separate requests. The behaviour before the translation memory.
 */
final class DirectTranslator implements TranslatorInterface
{
    public function translate(array $jobs, TranslationParameters $parameters, TranslationScope $scope): array
    {
        $deepL = GeneralUtility::makeInstance(DeepL::class);
        $results = [];
        foreach ($jobs as $jobKey => $job) {
            $translations = [];
            if ($job->separateRequests) {
                foreach ($job->texts as $text) {
                    $translation = $this->request($deepL, $text, $parameters);
                    $translations[] = $translation[0]['text'] ?? '';
                }
            } else {
                $translations = \array_map(
                    static fn (array $translation): string => $translation['text'],
                    $this->request($deepL, $job->texts, $parameters)
                );
            }
            $results[$jobKey] = $translations;
        }
        return $results;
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
