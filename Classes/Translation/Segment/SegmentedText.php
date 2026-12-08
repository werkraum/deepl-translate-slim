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
     */
    public function render(array $translations): string
    {
        $replacements = [];
        foreach ($this->segments as $position => $segment) {
            if (isset($translations[$position])) {
                $replacements[$segment->firstToken] = $position;
            }
        }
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
            $result .= $token;
        }
        return $result;
    }
}
