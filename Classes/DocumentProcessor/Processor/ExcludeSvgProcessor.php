<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\DocumentProcessor\Processor;

use Werkraum\DeeplTranslate\DocumentProcessor\DocumentProcessorInterface;

/**
 * Replaces inline <svg> elements with placeholders before the document is sent to DeepL
 * and puts the original elements back into the translation.
 *
 * DeepL (tag_handling_version v2) splits an element at the boundary between an inline
 * SVG and following text, e.g. <a><svg/> <span>Label</span></a> comes back as two links.
 * SVG markup carries no translatable text in most cases and is billed for nothing, so it
 * is kept out of the request. A <title> inside an SVG therefore stays untranslated.
 */
class ExcludeSvgProcessor implements DocumentProcessorInterface
{
    private const PLACEHOLDER_TAG = 'excludedsvg';

    /**
     * @var array<int, \DOMNode>
     */
    private array $excludedElements = [];

    public function extractFromDocument(\DOMDocument $document): void
    {
        $this->excludedElements = [];
        $svgElements = [];
        foreach ($document->getElementsByTagName('svg') as $svgElement) {
            $svgElements[] = $svgElement;
        }
        foreach ($svgElements as $svgElement) {
            // nested SVGs are moved together with their outermost SVG
            if (!$svgElement->parentNode instanceof \DOMNode || $this->hasSvgAncestor($svgElement)) {
                continue;
            }
            $index = \count($this->excludedElements);
            $this->excludedElements[$index] = $svgElement;
            $placeholder = $document->createElement(self::PLACEHOLDER_TAG, (string)$index);
            $svgElement->parentNode->replaceChild($placeholder, $svgElement);
        }
    }

    public function getTextsForTranslation(): array
    {
        return [];
    }

    public function setTranslations(array $texts): void
    {
    }

    public function embedInDocument(\DOMDocument $document): void
    {
        if ($this->excludedElements === []) {
            return;
        }
        $xpath = new \DOMXPath($document);
        foreach ($this->excludedElements as $index => $element) {
            $placeholder = $xpath->query('//' . self::PLACEHOLDER_TAG . "[normalize-space(.)='$index']")->item(0);
            if ($placeholder instanceof \DOMNode && $placeholder->parentNode instanceof \DOMNode) {
                $placeholder->parentNode->replaceChild($document->importNode($element, true), $placeholder);
            }
        }
        $this->excludedElements = [];
    }

    public function sendMultipleTranslationRequests(): bool
    {
        return false;
    }

    public static function getPriority(): int
    {
        // after ExcludeByCssProcessor (100), before content is split for translation
        return 95;
    }

    private function hasSvgAncestor(\DOMNode $node): bool
    {
        for ($parent = $node->parentNode; $parent instanceof \DOMNode; $parent = $parent->parentNode) {
            if (strtolower($parent->nodeName) === 'svg') {
                return true;
            }
        }
        return false;
    }
}
