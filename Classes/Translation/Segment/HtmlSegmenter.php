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
 * Splits HTML into segments: the runs of text and inline markup between block-level
 * boundaries, e.g. the content of a <p>, an <li> or an <h2> with its links and emphasis.
 *
 * Works on the token stream rather than on a DOM, so everything outside the segments
 * comes back byte for byte. Attributes inside a segment are replaced by a placeholder
 * (i="1"), so the cache key does not change with a link target, and are put back into
 * the translation. Runs without a letter are no segment and are never sent.
 */
final class HtmlSegmenter
{
    private const TOKEN_PATTERN = '#(<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)#s';
    private const OPAQUE_PATTERN = '#<(%s)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\1\s*>#is';
    private const ATTRIBUTE_PATTERN = '#([^\s=/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']+))?#';

    /**
     * Elements whose content is never translated and that end a segment.
     */
    private const OPAQUE = ['script', 'style', 'textarea', 'svg', 'math', 'template', 'noscript', 'iframe', 'object'];

    /**
     * Elements that stay inside a segment.
     */
    private const INLINE = [
        'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img',
        'input', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u',
        'var', 'wbr',
    ];

    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    private const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    /**
     * Parents of text that must not get a span around it: elements whose content is text
     * only, and elements whose children are not phrasing content.
     */
    private const NOT_WRAPPABLE = [
        'html', 'head', 'title', 'select', 'option', 'optgroup', 'datalist', 'textarea',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'colgroup', 'ul', 'ol', 'dl', 'menu',
    ];

    /**
     * Attributes DeepL reads, kept in the text that is sent.
     */
    private const KEPT_ATTRIBUTES = ['translate', 'lang', 'dir'];

    /**
     * @param list<string> $ignoredTags tags DeepL does not translate (configuration ignoreTags)
     */
    public function segment(string $html, array $ignoredTags = []): SegmentedText
    {
        $tokens = $this->tokenize($html, $ignoredTags);
        $segments = [];
        $headings = [];
        $stack = [];
        $run = [];
        $runContext = null;

        foreach ($tokens as $index => $token) {
            if ($token['type'] === 'text' || ($token['type'] === 'tag' && \in_array($token['name'], self::INLINE, true))) {
                if ($run === []) {
                    $runContext = $this->contextOf($stack);
                }
                $run[] = $index;
            } else {
                $this->flush($run, $tokens, $runContext, $segments, $headings);
                $run = [];
            }
            if ($token['type'] === 'tag') {
                $this->track($stack, $token);
            }
        }
        $this->flush($run, $tokens, $runContext, $segments, $headings);

        foreach ($segments as $position => $segment) {
            $context = $headings[$segment->contentUid] ?? '';
            if ($segment->contentUid > 0 && $context !== '' && $context !== $segment->plainText()) {
                $segments[$position] = $segment->withContext($context);
            }
        }

        return new SegmentedText(\array_column($tokens, 'value'), \array_values($segments));
    }

    /**
     * @param list<string> $ignoredTags
     * @return list<array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string}>
     */
    private function tokenize(string $html, array $ignoredTags): array
    {
        $opaque = \array_unique(\array_merge(self::OPAQUE, \array_diff(\array_map('strtolower', $ignoredTags), self::VOID, self::INLINE)));
        $opaquePattern = \sprintf(self::OPAQUE_PATTERN, \implode('|', \array_map(static fn (string $tag): string => \preg_quote($tag, '#'), $opaque)));

        $tokens = [];
        $offset = 0;
        \preg_match_all($opaquePattern, $html, $matches, \PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$element, $position]) {
            $this->appendTokens($tokens, \substr($html, $offset, $position - $offset));
            $tokens[] = ['type' => 'opaque', 'value' => $element, 'name' => '', 'closing' => false, 'selfClosing' => false, 'attributes' => ''];
            $offset = $position + \strlen($element);
        }
        $this->appendTokens($tokens, \substr($html, $offset));
        return $tokens;
    }

    /**
     * @param list<array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string}> $tokens
     */
    private function appendTokens(array &$tokens, string $html): void
    {
        foreach (\preg_split(self::TOKEN_PATTERN, $html, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $tokens[] = $this->classify($part);
        }
    }

    /**
     * @return array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string}
     */
    private function classify(string $part): array
    {
        if (\str_starts_with($part, '<!--') || \preg_match('#^<[!?]#', $part) === 1) {
            return ['type' => 'other', 'value' => $part, 'name' => '', 'closing' => false, 'selfClosing' => false, 'attributes' => ''];
        }
        if (\preg_match('#^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)(.*?)(/?)>$#s', $part, $matches) === 1) {
            $name = \strtolower($matches[2]);
            return [
                'type' => 'tag',
                'value' => $part,
                'name' => $name,
                'closing' => $matches[1] === '/',
                'selfClosing' => $matches[4] === '/' || \in_array($name, self::VOID, true),
                'attributes' => $matches[3],
            ];
        }
        if (\str_starts_with($part, '<') && \str_ends_with($part, '>') && \strlen($part) > 2) {
            return ['type' => 'other', 'value' => $part, 'name' => '', 'closing' => false, 'selfClosing' => false, 'attributes' => ''];
        }
        return ['type' => 'text', 'value' => $part, 'name' => '', 'closing' => false, 'selfClosing' => false, 'attributes' => ''];
    }

    /**
     * @param list<array{name: string, contentUid: int}> $stack
     * @param array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string} $token
     */
    private function track(array &$stack, array $token): void
    {
        if ($token['selfClosing']) {
            return;
        }
        if ($token['closing']) {
            for ($i = \count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i]['name'] === $token['name']) {
                    \array_splice($stack, $i);
                    return;
                }
            }
            return;
        }
        $contentUid = 0;
        if (\preg_match('#\bid\s*=\s*(["\']?)c(\d+)\1(?=[\s/>]|$)#i', $token['attributes'], $matches) === 1) {
            $contentUid = (int)$matches[2];
        }
        $stack[] = ['name' => $token['name'], 'contentUid' => $contentUid];
    }

    /**
     * @param list<array{name: string, contentUid: int}> $stack
     * @return array{contentUid: int, preformatted: bool, heading: bool, parent: string}
     */
    private function contextOf(array $stack): array
    {
        $contentUid = 0;
        $preformatted = false;
        $heading = false;
        foreach ($stack as $element) {
            if ($element['contentUid'] > 0) {
                $contentUid = $element['contentUid'];
            }
            $preformatted = $preformatted || $element['name'] === 'pre';
            $heading = $heading || \in_array($element['name'], self::HEADINGS, true);
        }
        $parent = $stack === [] ? '' : $stack[\count($stack) - 1]['name'];
        return ['contentUid' => $contentUid, 'preformatted' => $preformatted, 'heading' => $heading, 'parent' => $parent];
    }

    /**
     * Turns a run of text and inline tokens into segments. Inline elements have to be
     * balanced inside a segment: a tag without its counterpart in the run ends it.
     *
     * @param list<int> $run
     * @param list<array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string}> $tokens
     * @param array{contentUid: int, preformatted: bool, heading: bool, parent: string}|null $context
     * @param array<int, Segment> $segments
     * @param array<int, string> $headings
     */
    private function flush(array $run, array $tokens, ?array $context, array &$segments, array &$headings): void
    {
        if ($run === [] || $context === null) {
            return;
        }
        $open = [];
        foreach ($run as $position => $index) {
            $token = $tokens[$index];
            if ($token['type'] !== 'tag' || $token['selfClosing']) {
                continue;
            }
            if (!$token['closing']) {
                $open[] = $position;
                continue;
            }
            $last = \end($open);
            if ($last !== false && $tokens[$run[$last]]['name'] === $token['name']) {
                \array_pop($open);
                continue;
            }
            $this->flush(\array_slice($run, 0, $position), $tokens, $context, $segments, $headings);
            $this->flush(\array_slice($run, $position + 1), $tokens, $context, $segments, $headings);
            return;
        }
        if ($open !== []) {
            $first = $open[0];
            $this->flush(\array_slice($run, 0, $first), $tokens, $context, $segments, $headings);
            $this->flush(\array_slice($run, $first + 1), $tokens, $context, $segments, $headings);
            return;
        }

        $segment = $this->buildSegment($run, $tokens, $context);
        if ($segment === null) {
            return;
        }
        $segments[$run[0]] = $segment;
        \ksort($segments);
        if ($context['heading'] && $context['contentUid'] > 0 && !isset($headings[$context['contentUid']])) {
            $headings[$context['contentUid']] = $segment->plainText();
        }
    }

    /**
     * @param list<int> $run
     * @param list<array{type: string, value: string, name: string, closing: bool, selfClosing: bool, attributes: string}> $tokens
     * @param array{contentUid: int, preformatted: bool, heading: bool, parent: string} $context
     */
    private function buildSegment(array $run, array $tokens, array $context): ?Segment
    {
        $source = '';
        $original = '';
        $attributes = [];
        foreach ($run as $index) {
            $token = $tokens[$index];
            $original .= $token['value'];
            if ($token['type'] !== 'tag') {
                $source .= $token['value'];
                continue;
            }
            if ($token['closing']) {
                $source .= '</' . $token['name'] . '>';
                continue;
            }
            $kept = '';
            $hasOtherAttributes = false;
            foreach ($this->parseAttributes($token['attributes']) as [$name, $value]) {
                if (\in_array(\strtolower($name), self::KEPT_ATTRIBUTES, true)) {
                    $kept .= ' ' . $name . ($value !== null ? '=' . $value : '');
                } else {
                    $hasOtherAttributes = true;
                }
            }
            $placeholder = '';
            if ($hasOtherAttributes) {
                $attributes[] = $token['value'];
                $placeholder = ' i="' . \count($attributes) . '"';
            }
            $source .= '<' . $token['name'] . $placeholder . $kept . ($token['selfClosing'] && \str_ends_with(\rtrim($token['value'], '> '), '/') ? '/>' : '>');
        }

        $text = \html_entity_decode(\strip_tags($source), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if (\preg_match('/\p{L}/u', $text) !== 1) {
            return null;
        }

        $leading = '';
        $trailing = '';
        if (\preg_match('/^([ \t\n\r\f]*)(.*?)([ \t\n\r\f]*)$/s', $source, $matches) === 1) {
            [, $leading, $source, $trailing] = $matches;
        }
        if (!$context['preformatted']) {
            $source = (string)\preg_replace('/[ \t\n\r\f]+/', ' ', $source);
        }

        $first = $run[0];
        $last = $run[\count($run) - 1];
        $before = $tokens[$first - 1] ?? null;
        $after = $tokens[$last + 1] ?? null;
        $container = null;
        if (
            $before !== null && $after !== null
            && $before['type'] === 'tag' && !$before['closing'] && !$before['selfClosing']
            && $after['type'] === 'tag' && $after['closing'] && $after['name'] === $before['name']
            && !\in_array($before['name'], ['html', 'head'], true)
        ) {
            $container = $first - 1;
        }

        return new Segment(
            firstToken: $first,
            lastToken: $last,
            source: $source,
            attributes: $attributes,
            leadingWhitespace: $leading,
            trailingWhitespace: $trailing,
            contentUid: $context['contentUid'],
            container: $container,
            wrappable: $context['parent'] !== '' && !\in_array($context['parent'], self::NOT_WRAPPABLE, true),
        );
    }

    /**
     * @return list<array{0: string, 1: string|null}>
     */
    private function parseAttributes(string $attributes): array
    {
        $attributes = \trim(\rtrim(\trim($attributes), '/'));
        if ($attributes === '') {
            return [];
        }
        \preg_match_all(self::ATTRIBUTE_PATTERN, $attributes, $matches, \PREG_SET_ORDER);
        return \array_map(static fn (array $match): array => [$match[1], ($match[2] ?? '') !== '' ? $match[2] : null], $matches);
    }
}
