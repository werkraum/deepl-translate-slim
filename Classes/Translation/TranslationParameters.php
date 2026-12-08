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

/**
 * The DeepL request parameters of one page translation, apart from the texts.
 */
final readonly class TranslationParameters
{
    public function __construct(
        public string $sourceLanguage,
        public string $targetLanguage,
        public string $tagHandling = 'xml',
        public string $ignoreTags = '',
        public string $formality = '',
        public string $splitSentences = 'nonewlines',
        public int $preserveFormatting = 0,
        public string $nonSplittingTags = '',
        public int $outlineDetection = 1,
        public string $splittingTags = '',
        public string $glossaryId = '',
        public string $tagHandlingVersion = 'v1',
    ) {}

    /**
     * @param array<string, mixed> $configuration extension configuration of wr_deepl_translate
     */
    public static function fromConfiguration(array $configuration, string $sourceLanguage, string $targetLanguage, bool $supportsFormality): self
    {
        return new self(
            sourceLanguage: $sourceLanguage,
            targetLanguage: $targetLanguage,
            tagHandling: (string)($configuration['tag_handling'] ?? 'xml'),
            ignoreTags: (string)($configuration['ignoreTags'] ?? ''),
            formality: $supportsFormality ? (string)($configuration['formality'] ?? '') : '',
            splitSentences: (string)($configuration['splitSentences'] ?? 'nonewlines'),
            preserveFormatting: (int)($configuration['preserveFormatting'] ?? 0),
            nonSplittingTags: (string)($configuration['nonSplittingTags'] ?? ''),
            outlineDetection: (int)($configuration['outlineDetection'] ?? 1),
            splittingTags: (string)($configuration['splittingTags'] ?? ''),
            tagHandlingVersion: (string)($configuration['tag_handling_version'] ?? 'v1'),
        );
    }

    /**
     * The parameters as the DeepL client names them, the event UpdateDeeplTranslationParamsEvent included.
     *
     * @return array<string, string|int>
     */
    public function toDeepLParameters(): array
    {
        return [
            'source_lang' => $this->sourceLanguage,
            'target_lang' => $this->targetLanguage,
            'splitting_tags' => $this->splittingTags,
            'non_splitting_tags' => $this->nonSplittingTags,
            'ignore_tags' => $this->ignoreTags,
            'tag_handling' => $this->tagHandling,
            'formality' => $this->formality,
            'split_sentences' => $this->splitSentences,
            'preserve_formatting' => $this->preserveFormatting,
            'outline_detection' => $this->outlineDetection,
            'glossary_id' => $this->glossaryId,
            'tag_handling_version' => $this->tagHandlingVersion,
        ];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public static function fromDeepLParameters(array $parameters): self
    {
        return new self(
            sourceLanguage: (string)($parameters['source_lang'] ?? ''),
            targetLanguage: (string)($parameters['target_lang'] ?? ''),
            tagHandling: (string)($parameters['tag_handling'] ?? ''),
            ignoreTags: (string)($parameters['ignore_tags'] ?? ''),
            formality: (string)($parameters['formality'] ?? ''),
            splitSentences: (string)($parameters['split_sentences'] ?? ''),
            preserveFormatting: (int)($parameters['preserve_formatting'] ?? 0),
            nonSplittingTags: (string)($parameters['non_splitting_tags'] ?? ''),
            outlineDetection: (int)($parameters['outline_detection'] ?? 1),
            splittingTags: (string)($parameters['splitting_tags'] ?? ''),
            glossaryId: (string)($parameters['glossary_id'] ?? ''),
            tagHandlingVersion: (string)($parameters['tag_handling_version'] ?? ''),
        );
    }

    /**
     * Everything apart from the text that changes what DeepL returns.
     */
    public function fingerprint(): string
    {
        return \json_encode($this->toDeepLParameters(), \JSON_THROW_ON_ERROR);
    }
}
