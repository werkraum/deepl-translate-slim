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
use Werkraum\DeeplTranslate\DeepL\DeepLException;
use Werkraum\DeeplTranslate\Middleware\Event\UpdateDeeplTranslationParamsEvent;
use Werkraum\DeeplTranslate\Translation\Event\SegmentsTranslatedEvent;
use Werkraum\DeeplTranslate\Translation\Segment\HtmlSegmenter;
use Werkraum\DeeplTranslate\Translation\Segment\Segment;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentedText;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;

/**
 * Translation memory: cuts every text into segments, takes the translations it already
 * has from the database and sends only the missing segments to DeepL, all missing
 * segments of a page in as few requests as possible.
 *
 * The key of a segment is its source together with every parameter that changes the
 * result, the glossary included: the same paragraph on another page is a hit, a
 * changed paragraph or a new glossary is not.
 *
 * When DeepL fails, e.g. because the quota is exceeded, the translations received so
 * far are stored and an IncompleteTranslationException carries the page with the
 * remaining segments in the source language.
 */
final class SegmentTranslator implements TranslatorInterface
{
    /**
     * DeepL accepts at most 50 texts and 128 KiB per request.
     */
    private const MAX_TEXTS_PER_REQUEST = 50;
    private const MAX_BYTES_PER_REQUEST = 100_000;

    public function __construct(
        private readonly HtmlSegmenter $segmenter,
        private readonly SegmentRepository $repository,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    public function translate(array $jobs, TranslationParameters $parameters, TranslationScope $scope): array
    {
        $parameters = $this->effectiveParameters($parameters);
        $fingerprint = $parameters->fingerprint();
        $ignoredTags = GeneralUtility::trimExplode(',', $parameters->ignoreTags, true);

        /** @var array<array-key, array<array-key, SegmentedText>> $documents */
        $documents = [];
        /** @var array<string, Segment> $segments */
        $segments = [];
        $usages = [];
        foreach ($jobs as $jobKey => $job) {
            foreach ($job->texts as $textKey => $text) {
                $document = $this->segmenter->segment((string)$text, $ignoredTags);
                $documents[$jobKey][$textKey] = $document;
                foreach ($document->segments as $segment) {
                    $hash = $this->hash($segment, $fingerprint);
                    $segments[$hash] ??= $segment;
                    $usages[] = ['content_uid' => $segment->contentUid, 'hash' => $hash];
                }
            }
        }

        $now = \time();
        $translations = $this->repository->findTranslations(\array_keys($segments));
        if ($translations !== []) {
            $this->repository->markUsed(\array_keys($translations), $now);
        }
        $reused = $translations;
        $missing = \array_diff_key($segments, $translations);
        $new = [];
        $failure = null;
        if ($missing !== []) {
            try {
                $this->requestTranslations($missing, $parameters, $new);
            } catch (DeepLException $exception) {
                $failure = $exception;
            } finally {
                // what DeepL translated is paid for: keep it, even when a later request failed
                $this->store($new, $missing, $parameters, $now);
            }
            $translations += $new;
        }
        $this->repository->replaceUsage($scope->pageId, $parameters->targetLanguage, $usages);
        if ($new !== [] || $reused !== []) {
            $this->eventDispatcher->dispatch(new SegmentsTranslatedEvent(
                $scope->pageId,
                $parameters->sourceLanguage,
                $parameters->targetLanguage,
                \count($new),
                $this->countCharacters($segments, $new),
                \count($reused),
                $this->countCharacters($segments, $reused),
                $now,
            ));
        }

        $results = [];
        foreach ($documents as $jobKey => $texts) {
            foreach ($texts as $textKey => $document) {
                $translated = [];
                foreach ($document->segments as $position => $segment) {
                    $hash = $this->hash($segment, $fingerprint);
                    if (isset($translations[$hash])) {
                        $translated[$position] = $translations[$hash];
                    }
                }
                // text left in the source language is marked as such for screen readers (WCAG 3.1.2)
                $results[$jobKey][$textKey] = $document->render($translated, \strtolower($parameters->sourceLanguage));
            }
        }
        foreach ($jobs as $jobKey => $job) {
            $results[$jobKey] ??= [];
        }
        if ($failure !== null) {
            throw new IncompleteTranslationException($results, \count(\array_diff_key($segments, $translations)), $failure);
        }
        return $results;
    }

    /**
     * @param array<string, string> $new translation by hash
     * @param array<string, Segment> $missing
     */
    private function store(array $new, array $missing, TranslationParameters $parameters, int $now): void
    {
        if ($new === []) {
            return;
        }
        $this->repository->add(\array_map(
            static fn (string $hash): array => [
                'hash' => $hash,
                'source_lang' => $parameters->sourceLanguage,
                'target_lang' => $parameters->targetLanguage,
                'source_text' => $missing[$hash]->source,
                'translation' => $new[$hash],
                // what DeepL billed: the text including whitespace, without tags
                'characters' => CharacterCounter::count($missing[$hash]->source),
            ],
            \array_keys($new)
        ), $now);
    }

    /**
     * @param array<string, Segment> $segments
     * @param array<string, mixed> $hashes the segments to count, by hash
     */
    private function countCharacters(array $segments, array $hashes): int
    {
        $characters = 0;
        foreach (\array_intersect_key($segments, $hashes) as $segment) {
            $characters += CharacterCounter::count($segment->source);
        }
        return $characters;
    }

    /**
     * The parameters DeepL will receive, after listeners such as the glossary of the
     * Pro extension changed them, so that they become part of the key.
     */
    private function effectiveParameters(TranslationParameters $parameters): TranslationParameters
    {
        $event = $this->eventDispatcher->dispatch(new UpdateDeeplTranslationParamsEvent($parameters->toDeepLParameters() + ['text' => '']));
        return TranslationParameters::fromDeepLParameters($event->getParams());
    }

    private function hash(Segment $segment, string $fingerprint): string
    {
        return \sha1($segment->source . "\n" . $fingerprint);
    }

    /**
     * Sends the missing segments, grouped by their context (DeepL takes one context per
     * request) and cut into requests below the limits of the API.
     *
     * Stops at the first failed request, the translations received until then are in $translations.
     *
     * @param array<string, Segment> $missing
     * @param array<string, string> $translations translation by hash
     * @throws DeepLException
     */
    private function requestTranslations(array $missing, TranslationParameters $parameters, array &$translations): void
    {
        $byContext = [];
        foreach ($missing as $hash => $segment) {
            $byContext[$segment->context][$hash] = $segment->source;
        }

        $deepL = GeneralUtility::makeInstance(DeepL::class);
        foreach ($byContext as $context => $sources) {
            foreach ($this->chunk($sources) as $chunk) {
                $response = $deepL->translate(
                    \array_values($chunk),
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
                    (string)$context,
                );
                foreach (\array_keys($chunk) as $position => $hash) {
                    if (isset($response[$position]['text'])) {
                        $translations[$hash] = $response[$position]['text'];
                    }
                }
            }
        }
    }

    /**
     * @param array<string, string> $sources
     * @return list<array<string, string>>
     */
    private function chunk(array $sources): array
    {
        $chunks = [];
        $current = [];
        $bytes = 0;
        foreach ($sources as $hash => $source) {
            $size = \strlen(\rawurlencode($source)) + 6;
            if ($current !== [] && (\count($current) >= self::MAX_TEXTS_PER_REQUEST || $bytes + $size > self::MAX_BYTES_PER_REQUEST)) {
                $chunks[] = $current;
                $current = [];
                $bytes = 0;
            }
            $current[$hash] = $source;
            $bytes += $size;
        }
        if ($current !== []) {
            $chunks[] = $current;
        }
        return $chunks;
    }
}
