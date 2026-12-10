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
 * One translatable run of text and inline markup, e.g. the content of a paragraph.
 */
final readonly class Segment
{
    private const PLACEHOLDER_PATTERN = '#<([a-zA-Z][a-zA-Z0-9:-]*)\s[^>]*?\bi="(\d+)"[^>]*>#';

    /**
     * @param string $source the text sent to DeepL, attributes replaced by i="n"
     * @param list<string> $attributes original opening tags, placeholder i="n" is index n - 1
     * @param int|null $container token of the opening tag of the element whose whole content is this segment
     * @param bool $wrappable whether the segment may be wrapped in a span, false e.g. inside a title or an option
     */
    public function __construct(
        public int $firstToken,
        public int $lastToken,
        public string $source,
        public array $attributes = [],
        public string $leadingWhitespace = '',
        public string $trailingWhitespace = '',
        public int $contentUid = 0,
        public string $context = '',
        public ?int $container = null,
        public bool $wrappable = false,
    ) {}

    public function withContext(string $context): self
    {
        return new self(
            $this->firstToken,
            $this->lastToken,
            $this->source,
            $this->attributes,
            $this->leadingWhitespace,
            $this->trailingWhitespace,
            $this->contentUid,
            $context,
            $this->container,
            $this->wrappable,
        );
    }

    public function plainText(): string
    {
        return \trim((string)\preg_replace('/\s+/u', ' ', \html_entity_decode(\strip_tags($this->source), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }

    /**
     * Puts the original attributes back into a translation of the source.
     */
    public function restore(string $translation): string
    {
        $restored = \preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            fn (array $matches): string => $this->attributes[(int)$matches[2] - 1] ?? $matches[0],
            $translation
        );
        return $this->leadingWhitespace . ($restored ?? $translation) . $this->trailingWhitespace;
    }
}
