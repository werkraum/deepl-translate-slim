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

namespace Werkraum\DeeplTranslate\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\DeeplTranslate\Controller\CacheOverviewController;

final class CacheOverviewControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['werkraum/deepl-translate-slim'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => ['wr_deepl_translate' => ['authenticationKey' => 'fake-key:fx']],
    ];

    #[Test]
    public function theModuleShowsWhatTheTranslationMemoryHolds(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->insert('tx_deepl_segment', [
            'hash' => 'a', 'target_lang' => 'EN-GB', 'characters' => 1200, 'hits' => 3,
        ]);
        $module = $this->get(ModuleProvider::class)->getModule('deepl_translate_cache_overview', $backendUser);
        $request = (new ServerRequest('https://website.local/typo3/module/web/info/deeplCacheOverview'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'website.local', 'HTTPS' => 'on']))
            ->withAttribute('site', new NullSite())
            ->withAttribute('module', $module)
            ->withAttribute('route', $this->get(Router::class)->getRoute('deepl_translate_cache_overview'))
            ->withAttribute('moduleData', ModuleData::createFromModule($module, []));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $body = (string)$this->get(CacheOverviewController::class)->handleRequest($request)->getBody();

        self::assertStringContainsString('id="deepl-translation-memory"', $body);
        self::assertMatchesRegularExpression('#<td>EN-GB</td>\s*<td class="text-end">1</td>\s*<td class="text-end">1,200</td>\s*<td class="text-end">3,600</td>#', $body);
    }
}
