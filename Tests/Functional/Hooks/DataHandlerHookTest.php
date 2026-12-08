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

namespace Werkraum\DeeplTranslate\Tests\Functional\Hooks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\DeeplTranslate\Cache\DeeplCacheManager;
use Werkraum\DeeplTranslate\Hooks\DataHandlerHook;

final class DataHandlerHookTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/deepl-translate-slim'];

    public static function settings(): array
    {
        return [
            'clearing enabled' => ['1', '0', false],
            'clearing disabled' => ['0', '0', true],
            // with translation memory a changed page is noticed and renewed when it is requested
            'translation memory' => ['1', '1', true],
            'translation memory without its tables' => ['1', '1', false, true],
        ];
    }

    #[Test]
    #[DataProvider('settings')]
    public function savingAPageClearsItsTranslationUnlessItIsNotNeeded(string $clearCache, string $translationMemory, bool $kept, bool $withoutTables = false): void
    {
        if ($withoutTables) {
            $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment')->executeStatement('DROP TABLE tx_deepl_segment');
        }
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['wr_deepl_translate']['clearCache'] = $clearCache;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['wr_deepl_translate']['translationMemory'] = $translationMemory;
        $cache = $this->get(DeeplCacheManager::class)->getCache('deepl_translate_cache');
        $cache->set('translation', 'translated page', ['deeplPageId_1']);

        $fields = ['title' => 'Neu'];
        (new DataHandlerHook())->processDatamap_postProcessFieldArray('update', 'pages', 1, $fields, $this->get(DataHandler::class));

        self::assertSame($kept, $cache->has('translation'));
    }
}
