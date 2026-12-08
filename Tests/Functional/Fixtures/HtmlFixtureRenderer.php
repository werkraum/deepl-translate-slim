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

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * USER content object that outputs a fixture HTML document verbatim,
 * so a test controls the exact markup the translation middleware receives.
 */
final class HtmlFixtureRenderer
{
    /**
     * Text replacements applied to the fixture, so a test can change content between requests.
     *
     * @var array<string, string>
     */
    public static array $replacements = [];

    #[AsAllowedCallable]
    public function render(string $content, array $conf): string
    {
        $file = __DIR__ . '/Html/' . basename((string)($conf['file'] ?? ''));
        if (!is_file($file)) {
            throw new \RuntimeException('Fixture HTML file "' . $file . '" not found', 1765200000);
        }
        $replacements = self::$replacements;
        $page = $GLOBALS['TYPO3_REQUEST']?->getQueryParams()['page'] ?? null;
        if (is_string($page)) {
            // A paginated list shows different content on every page
            $replacements['<p>Randnotiz</p>'] = '<p>Randnotiz Seite ' . htmlspecialchars($page) . '</p>';
        }
        return strtr((string)file_get_contents($file), $replacements);
    }
}
