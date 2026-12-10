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

namespace Werkraum\DeeplTranslate\Tests\Functional\Fixtures;

use Werkraum\DeeplTranslate\DeepL\DeepL;
use Werkraum\DeeplTranslate\DeepL\DeepLException;

/**
 * Replaces the HTTP layer of the DeepL client, registered as XCLASS in functional tests.
 *
 * Everything above request() runs for real, the UpdateDeeplTranslationParamsEvent
 * included, so the recorded parameters are what would have been sent to DeepL.
 * A "translation" wraps every text run that contains a letter in EN(...), which
 * shows in the result what was sent and what was not.
 */
class FakeDeepL extends DeepL
{
    /**
     * @var list<array{resource: string, params: array<string, string>, texts: list<string>}>
     */
    public static array $requests = [];

    /**
     * Replaces the fake translation, e.g. to return the damaged markup DeepL sometimes returns.
     *
     * @var (\Closure(string): string)|null
     */
    public static ?\Closure $translation = null;

    /**
     * Translate requests DeepL answers before it reports the quota as exceeded (HTTP 456),
     * null for no limit.
     */
    public static ?int $quota = null;

    public static function reset(): void
    {
        self::$requests = [];
        self::$translation = null;
        self::$quota = null;
    }

    /**
     * @return list<array{resource: string, params: array<string, string>, texts: list<string>}>
     */
    public static function translateRequests(): array
    {
        return array_values(array_filter(self::$requests, static fn (array $request): bool => $request['resource'] === 'translate'));
    }

    public static function fakeTranslate(string $text, array $ignoreTags = ['script', 'style']): string
    {
        $preserved = [];
        if ($ignoreTags !== []) {
            $pattern = '#<(' . implode('|', array_map('preg_quote', $ignoreTags)) . ')\b[^>]*>.*?</\1\s*>#is';
            $text = (string)preg_replace_callback($pattern, static function (array $matches) use (&$preserved): string {
                $preserved[] = $matches[0];
                return "\x00" . (count($preserved) - 1) . "\x00";
            }, $text);
        }
        $parts = preg_split('#(<!--.*?-->|<[^>]*>)#s', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0 && preg_match('/\p{L}/u', html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                $parts[$index] = preg_replace('/^(\s*)(.*?)(\s*)$/su', '$1EN($2)$3', $part);
            }
        }
        return (string)preg_replace_callback('/\x00(\d+)\x00/', static fn (array $m): string => $preserved[(int)$m[1]], implode('', $parts));
    }

    protected function request(string $url, string $body = '', string $method = 'POST', array $headers = [])
    {
        $resource = (string)preg_replace('#^https?://[^/]+/v\d+/#', '', $url);
        $params = [];
        $texts = [];
        // an array of texts is sent rawurlencoded and in front, a single text through http_build_query()
        $decodeText = str_starts_with($body, '&text=') ? 'rawurldecode' : 'urldecode';
        foreach ($body === '' ? [] : explode('&', $body) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            if ($key === 'text') {
                $texts[] = $decodeText($value);
            } else {
                $params[$key] = urldecode($value);
            }
        }
        self::$requests[] = ['resource' => $resource, 'params' => $params, 'texts' => $texts];

        if ($resource === 'languages') {
            return [
                ['language' => 'EN-GB', 'name' => 'English (British)', 'supports_formality' => false],
                ['language' => 'FR', 'name' => 'French', 'supports_formality' => true],
            ];
        }
        if ($resource === 'translate') {
            if (self::$quota !== null && self::$quota-- <= 0) {
                // what DeepL::request() makes of the answer of DeepL
                throw new DeepLException('Quota exceeded', 456);
            }
            $ignoreTags = array_filter(explode(',', $params['ignore_tags'] ?? ''));
            return [
                'translations' => array_map(
                    static fn (string $text): array => [
                        'detected_source_language' => 'DE',
                        'text' => self::$translation !== null ? (self::$translation)($text) : self::fakeTranslate($text, $ignoreTags),
                    ],
                    $texts
                ),
            ];
        }
        return [];
    }
}
