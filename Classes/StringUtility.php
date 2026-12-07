<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate;

class StringUtility
{

    public static function normalizeUtf8(string $html): string
    {
        return mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8');
    }

    /**
     * Matches a single tag including quoted attribute values that may contain ">".
     */
    private const TAG_PATTERN = '<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';

    /**
     * Collapse runs of ASCII whitespace in text content into a single space.
     *
     * DeepL bills every character of the submitted text including whitespace,
     * while markup is free. Template indentation therefore costs money without
     * changing the rendered result.
     *
     * Only text between tags is changed. Tags and their attribute values,
     * HTML comments, the content of <pre>, <textarea>, <script> and <style>
     * as well as non-breaking spaces are kept untouched.
     */
    public static function collapseWhitespace(string $html): string
    {
        // keep elements with significant whitespace as a whole
        $preserved = [];
        $result = preg_replace_callback(
            '#<(pre|textarea|script|style)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\1\s*>#is',
            static function (array $matches) use (&$preserved): string {
                $preserved[] = $matches[0];
                return "\x00" . (count($preserved) - 1) . "\x00";
            },
            $html
        );
        if ($result === null) {
            return $html;
        }

        // odd indexes are comments and tags, even indexes are text
        $parts = preg_split('#(<!--.*?-->|' . self::TAG_PATTERN . ')#s', $result, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0 && $part !== '') {
                $parts[$index] = preg_replace('/[ \t\n\r\f]+/', ' ', $part) ?? $part;
            }
        }

        $result = preg_replace_callback(
            '/\x00(\d+)\x00/',
            static fn (array $matches): string => $preserved[(int)$matches[1]],
            implode('', $parts)
        );

        return $result === null ? $html : trim($result, " \t\n\r\f");
    }

}
