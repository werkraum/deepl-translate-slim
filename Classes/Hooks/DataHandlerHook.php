<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Hooks;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Werkraum\DeeplTranslate\Cache\DeeplCacheManager;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;

class DataHandlerHook
{

    /**
     * @param string $action The action to perform, e.g. 'update'.
     * @param string $table The table affected by action, e.g. 'fe_users'.
     * @param int $uid The uid of the record affected by action.
     * @param array $modifiedFields The modified fields of the record.
     */
    public function processDatamap_postProcessFieldArray(
        $action,
        $table,
        $uid,
        array &$modifiedFields,
        DataHandler $dataHandler
    ): void {
        $configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('wr_deepl_translate');
        // with translation memory the middleware notices a changed page itself and translates
        // only what changed, clearing the translation here would only cost a cache miss
        if (!(bool)($configuration['clearCache'] ?? false)) {
            return;
        }
        if ((bool)($configuration['translationMemory'] ?? true)
            && (new SegmentRepository(GeneralUtility::makeInstance(ConnectionPool::class)))->isAvailable()
        ) {
            return;
        }

        if ($action === 'update' && $table === 'pages') {
            $this->clearDeeplCacheForPage($uid);
        }
        if ($action === 'update' && $table === 'tt_content') {
            // DataHandler::getPID() is gone in TYPO3 v14
            $record = BackendUtility::getRecord($table, $uid, 'pid', '', false);
            if ($record !== null) {
                $this->clearDeeplCacheForPage((int)$record['pid']);
            }
        }
        if ($action === 'new' && $table === 'tt_content') {
            $pid = $modifiedFields['pid'];
            $this->clearDeeplCacheForPage($pid);
        }
    }

    private function clearDeeplCacheForPage(int $page): void
    {
        GeneralUtility::makeInstance(DeeplCacheManager::class)
            ->flushCachesByTag("deeplPageId_$page");
    }
}
