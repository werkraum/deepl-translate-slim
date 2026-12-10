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
 * DeepL failed for part of the texts, e.g. because the quota is exceeded. Carries
 * the results with every text DeepL could not translate left in the source language.
 */
final class IncompleteTranslationException extends \RuntimeException
{
    /**
     * @param array<array-key, array<array-key, string>> $results translations, keyed like the jobs
     */
    public function __construct(
        public readonly array $results,
        public readonly int $untranslatedSegments,
        \Throwable $previous,
    ) {
        parent::__construct(
            $untranslatedSegments . ' text blocks stay untranslated: ' . $previous->getMessage(),
            1765400000,
            $previous
        );
    }
}
