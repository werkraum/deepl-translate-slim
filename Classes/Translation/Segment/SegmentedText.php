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

namespace Werkraum\DeeplTranslate\Translation\Segment;

/**
 * A text cut into tokens, with the segments among them that are translated.
 */
final readonly class SegmentedText
{
    /**
     * @param list<string> $tokens
     * @param list<Segment> $segments in document order
     */
    public function __construct(
        public array $tokens,
        public array $segments,
    ) {}

    /**
     * @param array<int, string> $translations translated sources, keyed like $segments
     * @param string $untranslatedLanguage language of the source, marks every segment without translation
     *                                     with it (lang attribute of its element or a span around it)
     */
    public function render(array $translations, string $untranslatedLanguage = ''): string
    {
        $replacements = [];
        $markedTags = [];
        $spans = [];
        foreach ($this->segments as $position => $segment) {
            if (isset($translations[$position])) {
                $replacements[$segment->firstToken] = $position;
            } elseif ($untranslatedLanguage !== '') {
                if ($segment->container !== null) {
                    $markedTags[$segment->container] = self::withLanguage($this->tokens[$segment->container], $untranslatedLanguage);
                } elseif ($segment->wrappable) {
                    $spans[$segment->firstToken] = $segment->lastToken;
                }
            }
        }
        $spanEnds = \array_flip($spans);
        $result = '';
        $skipUntil = -1;
        foreach ($this->tokens as $index => $token) {
            if ($index <= $skipUntil) {
                continue;
            }
            if (isset($replacements[$index])) {
                $segment = $this->segments[$replacements[$index]];
                $result .= $segment->restore($translations[$replacements[$index]]);
                $skipUntil = $segment->lastToken;
                continue;
            }
            if (isset($spans[$index])) {
                $result .= '<span lang="' . \htmlspecialchars($untranslatedLanguage) . '">';
            }
            $result .= $markedTags[$index] ?? $token;
            if (isset($spanEnds[$index])) {
                $result .= '</span>';
            }
        }
        return $result;
    }

    /**
     * Sets the lang attribute of an opening tag, replacing one it has.
     */
    private static function withLanguage(string $tag, string $language): string
    {
        $attribute = 'lang="' . \htmlspecialchars($language) . '"';
        $replaced = \preg_replace('#(?<=\s)lang\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+)#i', $attribute, $tag, 1, $count);
        if ($count > 0) {
            return (string)$replaced;
        }
        return (string)\preg_replace('#\s*(/?>)$#', ' ' . $attribute . '$1', $tag, 1);
    }
}
