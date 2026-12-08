<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Tree\View\PageTreeView;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\Backend\TaggableBackendInterface;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Werkraum\DeeplTranslate\Cache\DeeplCacheManager;
use Werkraum\DeeplTranslate\UserFunc\LanguageProvider;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;

/**
 * Lists the cached DeepL translations per page and target language below the
 * "Info" / "Status" module.
 *
 * This used to extend the "Localization overview" controller of EXT:info. That
 * class is internal and became a readonly class with private methods in
 * TYPO3 v14, so the parts this module needs live here now.
 */
class CacheOverviewController
{
    private const CACHE_IDENTIFIER = 'deepl_translate_cache';

    /**
     * Typo3DatabaseBackend names its table "cache_<identifier>".
     * TYPO3 v14 removed Typo3DatabaseBackend::getCacheTable().
     */
    private const CACHE_TABLE = 'cache_' . self::CACHE_IDENTIFIER;

    /**
     * @var string[]
     */
    protected array $deeplLanguages = [];

    public function __construct(
        protected readonly IconFactory $iconFactory,
        protected readonly UriBuilder $uriBuilder,
        protected readonly ModuleProvider $moduleProvider,
        protected readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly SegmentRepository $segmentRepository,
    ) {
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $backendUser = $this->getBackendUser();
        $languageService = $this->getLanguageService();
        $module = $request->getAttribute('module');
        $pageId = (int)($request->getQueryParams()['id'] ?? $request->getParsedBody()['id'] ?? 0);
        $pageInfo = BackendUtility::readPageAccess($pageId, $backendUser->getPagePermsClause(Permission::PAGE_SHOW)) ?: [];

        $accessContent = ($pageId && $pageInfo !== []) || ($backendUser->isAdmin() && $pageId === 0);
        if ($pageId === 0 && $backendUser->isAdmin()) {
            $pageInfo = ['title' => '[root-level]', 'uid' => 0, 'pid' => 0];
        }

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle(
            $languageService->sL($module->getTitle()),
            $pageId !== 0 && isset($pageInfo['title']) ? $pageInfo['title'] : ''
        );
        $view->assign('accessContent', $accessContent);
        $view->assign('memoryStatistics', $this->segmentRepository->isAvailable() ? $this->segmentRepository->statistics() : []);
        if ($accessContent) {
            $this->setPageInformation($view, $pageInfo);
            $view->assign('id', $pageId);
            $view->makeDocHeaderModuleMenu(['id' => $pageId]);
            $this->addViewButton($view, $pageInfo);
        }

        $this->initializeDeeplLanguages($request);
        $moduleData = $request->getAttribute('moduleData');
        $allowedModuleOptions = $this->getAllowedModuleOptions();
        if ($moduleData->cleanUp($allowedModuleOptions)) {
            $backendUser->pushModuleData($moduleData->getModuleIdentifier(), $moduleData->toArray());
        }
        $currentDepth = (int)$moduleData->get('depth');

        if ($accessContent && $pageId) {
            $tree = $this->getTree($pageId, $currentDepth);
            $view->assignMultiple([
                'pageUid' => $pageId,
                'depthDropdownOptions' => $allowedModuleOptions['depth'],
                'depthDropdownCurrentValue' => $currentDepth,
                'content' => $this->renderL10nTable($tree, $request),
            ]);
        }
        return $view->renderResponse('DeeplCacheOverview');
    }

    protected function getAllowedModuleOptions(): array
    {
        $lang = $this->getLanguageService();
        $menuArray = [
            'depth' => [
                0 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_0'),
                1 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_1'),
                2 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_2'),
                3 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_3'),
                4 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_4'),
                999 => $lang->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.depth_infi'),
            ],
        ];
        // Languages:
        $menuArray['lang'] = [];
        foreach ($this->deeplLanguages as $language) {
            $menuArray['lang'][$language] = $language;
        }
        return $menuArray;
    }

    protected function getTree(int $pageId, int $depth): PageTreeView
    {
        $tree = GeneralUtility::makeInstance(PageTreeView::class);
        $tree->init('AND ' . $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW));
        $tree->tree[] = ['row' => BackendUtility::getRecordWSOL('pages', $pageId)];
        if ($depth) {
            $tree->getTree($pageId, $depth);
        }
        return $tree;
    }

    private function initializeDeeplLanguages(ServerRequestInterface $request): void
    {
        /** @var SiteInterface $currentSite */
        $currentSite = $request->getAttribute('site');
        if ($currentSite instanceof NullSite) {
            $this->deeplLanguages = [''];
            return;
        }
        $allowedLanguages = (string)($currentSite->getConfiguration()['default_deepl_allowed_languages'] ?? '');
        if ($allowedLanguages !== '') {
            $this->deeplLanguages = explode(',', $allowedLanguages);
        }
    }

    private function setPageInformation(ModuleTemplate $view, array $pageInfo): void
    {
        if ($pageInfo === []) {
            return;
        }
        $docHeader = $view->getDocHeaderComponent();
        // setPageBreadcrumb() replaces setMetaInformation() in TYPO3 v14,
        // which deprecates the latter. TYPO3 v13 only has setMetaInformation().
        if (method_exists($docHeader, 'setPageBreadcrumb')) {
            $docHeader->setPageBreadcrumb($pageInfo);
        } else {
            $docHeader->setMetaInformation($pageInfo);
        }
    }

    private function addViewButton(ModuleTemplate $view, array $pageInfo): void
    {
        if (!isset($pageInfo['uid'])) {
            return;
        }
        $previewUriBuilder = PreviewUriBuilder::create($pageInfo);
        if (!$previewUriBuilder->isPreviewable()) {
            return;
        }
        $previewDataAttributes = $previewUriBuilder
            ->withRootLine(BackendUtility::BEgetRootLine($pageInfo['uid']))
            ->buildDispatcherDataAttributes();
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $viewButton = $buttonBar->makeLinkButton()
            ->setHref('#')
            ->setDataAttributes($previewDataAttributes ?? [])
            ->setDisabled(!$previewDataAttributes)
            ->setTitle($this->getLanguageService()->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.showPage'))
            ->setIcon($this->iconFactory->getIcon('actions-view-page', IconSize::SMALL))
            ->setShowLabelText(true);
        $buttonBar->addButton($viewButton, ButtonBar::BUTTON_POSITION_LEFT, 2);
    }

    protected function renderL10nTable(PageTreeView $tree, ServerRequestInterface $request): string
    {
        $lang = $this->getLanguageService();
        $backendUser = $this->getBackendUser();
        // Title length:
        $titleLen = (int)$backendUser->uc['titleLen'];
        // Put together the TREE:
        $output = '';
        $langRecUids = [];

        $userTsConfig = $backendUser->getTSConfig();
        $showPageId = !empty($userTsConfig['options.']['pageTree.']['showPageIdWithTitle']);

        $languageMapping = $this->getLanguageProvider()->getOptions();
        $cacheManager = $this->getCacheManager();

        $pageModule = 'web_layout';
        $pageModuleAccess = $this->moduleProvider->accessGranted($pageModule, $backendUser);

        // body
        foreach ($tree->tree as $data) {
            $tCells = [];
            $langRecUids[0][] = $data['row']['uid'];
            $pageTitle = ($showPageId ? '[' . (int)$data['row']['uid'] . '] ' : '') . GeneralUtility::fixed_lgd_cs($data['row']['title'], $titleLen);
            // Page icons / titles etc.
            if ($pageModuleAccess) {
                $pageModuleLink = (string)$this->uriBuilder->buildUriFromRoute($pageModule, ['id' => $data['row']['uid'], 'SET' => ['language' => 0]]);
                $pageModuleLink = '<a href="' . htmlspecialchars($pageModuleLink) . '" title="' . $lang->sL('LLL:EXT:info/Resources/Private/Language/locallang_webinfo.xlf:lang_renderl10n_editPage') . '">' . htmlspecialchars($pageTitle) . '</a>';
            } else {
                $pageModuleLink = htmlspecialchars($pageTitle);
            }
            $icon = '<span title="' . BackendUtility::getRecordIconAltText($data['row'], 'pages') . '">'
                . $this->iconFactory->getIconForRecord('pages', $data['row'], IconSize::SMALL)->setTitle(BackendUtility::getRecordIconAltText($data['row'], 'pages', false))->render()
                . '</span>';
            if ($this->getBackendUser()->recordEditAccessInternals('pages', $data['row'])) {
                $icon = BackendUtility::wrapClickMenuOnIcon($icon, 'pages', $data['row']['uid']);
            }

            $tCells[] = '<td' . (!empty($data['row']['_CSSCLASS']) ? ' class="' . $data['row']['_CSSCLASS'] . '"' : '') . '>' .
                (!empty($data['depthData']) ? $data['depthData'] : '') .
                ($data['HTML'] ?? '') .
                $icon .
                $pageModuleLink .
                ((string)$data['row']['nav_title'] !== '' ? ' [Nav: <em>' . htmlspecialchars(GeneralUtility::fixed_lgd_cs($data['row']['nav_title'], $titleLen)) . '</em>]' : '') .
                '</td>';

            foreach ($this->deeplLanguages as $language) {
                $backend = $cacheManager->getCache(self::CACHE_IDENTIFIER)->getBackend();
                $content = [];
                if ($backend instanceof TaggableBackendInterface) {
                    $tag = 'deeplPage';
                    $tag .= '_' . (int)$data['row']['uid'] . '_';
                    $tag .= $language;
                    $ids = $backend->findIdentifiersByTag($tag);

                    foreach ($ids as $identifier) {
                        if ($backend instanceof Typo3DatabaseBackend) {
                            $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
                                ->getQueryBuilderForTable(self::CACHE_TABLE);
                            $cacheRow = $queryBuilder->select('expires')
                                ->from(self::CACHE_TABLE)
                                ->where(
                                    $queryBuilder->expr()
                                        ->eq('identifier', $queryBuilder->createNamedParameter($identifier)),
                                    $queryBuilder->expr()
                                        ->gte('expires', $queryBuilder->createNamedParameter(
                                            GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('date', 'timestamp')
                                        )
                                ))
                                ->executeQuery()
                                ->fetchAssociative();
                            if (!empty($cacheRow)) {
                                $content []= (new \DateTime('@' . $cacheRow['expires']))->format('d.m.Y H:i') . ' ' . \substr((string) $identifier, 0, 5) . '[...]';
                            }
                        } else {
                            $content []= substr((string) $identifier, 0, 5) . '[...]';
                        }
                    }
                }

                $tCells []= '<td class="col-border-left">' . \implode("\n", $content) . '</td>';
            }

            $output .= '
				<tr>
					' . implode('
					', $tCells) . '
				</tr>';
        }

        // header
        $tCells = [];
        $tCells[] = '<th style="min-width: 200px">' . $lang->sL('LLL:EXT:info/Resources/Private/Language/locallang_webinfo.xlf:lang_renderl10n_page') . '</th>';
        foreach ($this->deeplLanguages as $language) {
            $label = $language;
            foreach ($languageMapping as $item) {
                if ($language === $item['language']) {
                    $label .= ' - ';
                    $label .= $item['name'];
                    break;
                }
            }
            $tCells []= '<th class="col-border-left">' . $label . '</th>';
        }
        return '<div class="table-fit"><table class="table table-striped table-hover" id="langTable"><thead><tr>' .
        implode('', $tCells) .
        '</tr>' .
        '</thead>' .
        '<tbody>' .
        $output .
        '</tbody>' .
        '</table>' .
        '</div>';
    }

    protected function getLanguageProvider(): LanguageProvider
    {
        return GeneralUtility::makeInstance(LanguageProvider::class);
    }

    protected function getCacheManager(): DeeplCacheManager
    {
        return GeneralUtility::makeInstance(DeeplCacheManager::class);
    }

    protected function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
