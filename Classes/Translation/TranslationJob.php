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
 * Texts of one document processor, or the remaining document, to be translated.
 */
final readonly class TranslationJob
{
    /**
     * @param array<array-key, string> $texts HTML or plain text
     * @param bool $separateRequests DocumentProcessorInterface::sendMultipleTranslationRequests()
     */
    public function __construct(
        public array $texts,
        public bool $separateRequests = false,
    ) {}
}
