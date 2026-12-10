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
 * Counts characters the way DeepL bills them: the text including whitespace, without tags.
 */
final class CharacterCounter
{
    /**
     * @param list<string> $ignoredTags elements that are not translated, removed together with their content
     */
    public static function count(string $html, array $ignoredTags = []): int
    {
        foreach ($ignoredTags as $tag) {
            // preg_replace() returns null when PCRE gives up, e.g. at its backtrack limit on a whole page:
            // better to count too much than to report that nothing was billed
            $html = \preg_replace('#<(' . \preg_quote($tag, '#') . ')\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        }
        return \mb_strlen(\html_entity_decode(\strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }
}
