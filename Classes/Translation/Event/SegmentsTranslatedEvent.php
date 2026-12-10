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

namespace Werkraum\DeeplTranslate\Translation\Event;

/**
 * Dispatched after a page was translated with translation memory: what DeepL billed for
 * and what was taken from the memory instead. Each text block counts once per page.
 */
final class SegmentsTranslatedEvent
{
    public function __construct(
        public readonly int $pageId,
        public readonly string $sourceLanguage,
        public readonly string $targetLanguage,
        public readonly int $billedSegments,
        public readonly int $billedCharacters,
        public readonly int $reusedSegments,
        public readonly int $reusedCharacters,
        /** Unix time the translation run started at */
        public readonly int $timestamp,
    ) {}
}
