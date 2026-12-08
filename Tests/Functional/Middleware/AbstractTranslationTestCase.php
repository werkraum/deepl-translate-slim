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

namespace Werkraum\DeeplTranslate\Tests\Functional\Middleware;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\DeeplTranslate\DeepL\DeepL;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\FakeDeepL;
use Werkraum\DeeplTranslate\Tests\Functional\Fixtures\HtmlFixtureRenderer;
use Werkraum\DeeplTranslatePro\EventListener\UpdateDeeplTranslationParamsEventListener;

/**
 * Renders a fixture page through the frontend and the DeepL translation middleware,
 * with the Pro extension loaded and the DeepL HTTP layer replaced by FakeDeepL.
 */
abstract class AbstractTranslationTestCase extends FunctionalTestCase
{
    protected const FIXTURES = __DIR__ . '/../Fixtures/';

    protected array $coreExtensionsToLoad = ['frontend', 'backend', 'extbase', 'fluid'];

    protected array $testExtensionsToLoad = [
        'werkraum/deepl-translate-slim',
        'werkraum/deepl-translate',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'wr_deepl_translate' => [
                'authenticationKey' => 'fake-key:fx',
                'host' => 'api-free.deepl.com',
                'tag_handling' => 'html',
                'tag_handling_version' => 'v2',
                'ignoreTags' => 'script,style,img,audio,video',
                'formality' => 'default',
                'splitSentences' => 'nonewlines',
                'preserveFormatting' => '0',
                'nonSplittingTags' => '',
                'outlineDetection' => '1',
                'splittingTags' => '',
                'clearCache' => '0',
                'collapseWhitespace' => '1',
                'translationMemory' => '0',
            ],
        ],
        'SYS' => [
            'Objects' => [
                DeepL::class => ['className' => FakeDeepL::class],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        FakeDeepL::reset();
        HtmlFixtureRenderer::$replacements = [];
        // Pro asks the DeepL glossary API for a matching glossary once per language pair and process
        UpdateDeeplTranslationParamsEventListener::$cache = ['de' => ['EN-GB' => '', 'FR' => '']];
        $this->importCSVDataSet(self::FIXTURES . 'pages.csv');
        $this->writeSiteConfiguration();
        $this->setUpFrontendRootPage(1, [
            'setup' => ['EXT:wr_deepl_translate/Tests/Functional/Fixtures/setup.typoscript'],
            'constants' => ['EXT:wr_deepl_translate/Tests/Functional/Fixtures/' . $this->fixtureConstants()],
        ]);
    }

    protected function fixtureConstants(): string
    {
        return 'page.constants.typoscript';
    }

    /**
     * @param list<string> $remove settings missing from the site configuration, as in a site created before they existed
     */
    protected function writeSiteConfiguration(array $override = [], array $remove = []): void
    {
        $configuration = array_replace([
            'rootPageId' => 1,
            'base' => 'https://website.local/',
            'languages' => [
                [
                    'languageId' => 0,
                    'title' => 'Deutsch',
                    'navigationTitle' => 'Deutsch',
                    'enabled' => true,
                    'base' => '/',
                    'locale' => 'de_DE.UTF-8',
                    'flag' => 'de',
                    'hreflang' => 'de-DE',
                ],
            ],
            'default_deepl_source_language' => 0,
            'default_deepl_allowed_languages' => 'EN-GB,FR',
            'deepl_exclude_elements_by_selector' => '.notranslate',
            'deepl_split_content_by_selectors' => 'header,main,footer',
            'deepl_replace_links' => true,
            'deepl_replace_links_attribute' => 'hreflang',
            'deepl_hreflang' => false,
            'deepl_recaptcha' => false,
            'deepl_recaptcha_redirect_to_page' => 't3://page?uid=2',
            'deepl_translated_by_machine' => '',
            'deepl_translate_translated_by_machine' => false,
            'deepl_translated_by_machine_target' => '',
        ], $override);
        $configuration = array_diff_key($configuration, array_flip($remove));
        $this->get(SiteWriter::class)->write('website', $configuration);
        $this->get(CacheManager::class)->flushCaches();
    }

    protected function requestPage(string $query = 'deepl=EN-GB', int $pageId = 1): ResponseInterface
    {
        $uri = 'https://website.local/' . ($pageId === 1 ? '' : 'captcha') . ($query !== '' ? '?' . $query : '');
        return $this->executeFrontendSubRequest(new InternalRequest($uri));
    }

    protected function body(ResponseInterface $response): string
    {
        $body = $response->getBody();
        $body->rewind();
        return self::normalizeSerialization($body->getContents());
    }

    /**
     * DOMDocument::saveHTML() serializes differently depending on the libxml version:
     * characters outside ASCII as named entities (&auml;) or as UTF-8 (ä), and an
     * attribute value containing a double quote in single quotes or as &quot;.
     * Assertions compare UTF-8 and double quoted attributes.
     */
    protected static function normalizeSerialization(string $html): string
    {
        $html = (string)preg_replace_callback(
            '/(\s[\w:@.\[\]-]+)=\'([^\']*)\'/',
            static fn (array $matches): string => $matches[1] . '="' . str_replace('"', '&quot;', $matches[2]) . '"',
            $html
        );
        return (string)preg_replace_callback(
            '/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i',
            static function (array $matches): string {
                $character = html_entity_decode($matches[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return $character !== $matches[0] && preg_match('/[^\x00-\x7F]/', $character) ? $character : $matches[0];
            },
            $html
        );
    }
}
