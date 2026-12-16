<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Backend\Form\Element;

use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Tells in the DeepL tab of the site configuration that the authentication key is missing
 * and where it has to be entered. The element renders no input, so nothing is saved.
 */
class AuthenticationKeyNoticeElement extends AbstractFormElement
{
    private const LL = 'LLL:EXT:wr_deepl_translate/Resources/Private/Language/locallang.xlf:';

    /**
     * "Admin Tools > Settings" in TYPO3 v13, "System > Settings" in v14, which keeps the v13 identifier as alias
     */
    private const SETTINGS_MODULE = 'tools_toolssettings';

    public function __construct(
        private readonly ModuleProvider $moduleProvider,
        private readonly UriBuilder $uriBuilder,
        private readonly IconFactory $iconFactory,
    ) {}

    public function render(): array
    {
        $resultArray = $this->initializeResultArray();
        $languageService = $this->getLanguageService();

        $settingsModule = $this->getSettingsModule();
        $settingsPath = htmlspecialchars($this->getModulePath($settingsModule));
        if ($settingsModule !== null && $this->getBackendUser()->isSystemMaintainer()) {
            $uri = (string)$this->uriBuilder->buildUriFromRoute($settingsModule->getIdentifier());
            $settingsPath = '<a href="' . htmlspecialchars($uri) . '">' . $settingsPath . '</a>';
        }

        $paragraphs = [
            sprintf(htmlspecialchars($languageService->sL(self::LL . 'site.deepl_authentication_key_notice.where')), $settingsPath),
            htmlspecialchars($languageService->sL(self::LL . 'site.deepl_authentication_key_notice.account')),
        ];
        if (ExtensionManagementUtility::isLoaded('deepl_translate_pro')) {
            $paragraphs[] = htmlspecialchars($languageService->sL(self::LL . 'site.deepl_authentication_key_notice.admin_key'));
        }
        $paragraphs[] = htmlspecialchars($languageService->sL(self::LL . 'site.deepl_authentication_key_notice.afterwards'));

        $icon = $this->iconFactory->getIcon(ContextualFeedbackSeverity::WARNING->getIconIdentifier(), IconSize::SMALL)->render();
        $resultArray['html'] = '<div class="formengine-field-item t3js-formengine-field-item">'
            . '<div class="callout callout-warning">'
                . '<div class="callout-icon"><span class="icon-emphasized">' . $icon . '</span></div>'
                . '<div class="callout-content">'
                    . '<div class="callout-title">' . htmlspecialchars($languageService->sL(self::LL . 'site.deepl_authentication_key_notice.title')) . '</div>'
                    . '<div class="callout-body"><p>' . implode('</p><p>', $paragraphs) . '</p></div>'
                . '</div>'
            . '</div>'
            . '</div>';

        return $resultArray;
    }

    private function getSettingsModule(): ?ModuleInterface
    {
        if (!$this->moduleProvider->isModuleRegistered(self::SETTINGS_MODULE)) {
            return null;
        }
        return $this->moduleProvider->getModule(self::SETTINGS_MODULE, null, false);
    }

    /**
     * The menu path as the backend shows it, e.g. "System > Settings"
     */
    private function getModulePath(?ModuleInterface $module): string
    {
        if ($module === null) {
            return $this->getLanguageService()->sL(self::LL . 'site.deepl_authentication_key_notice.settings_module');
        }
        $titles = [];
        for ($current = $module; $current !== null; $current = $current->getParentModule()) {
            array_unshift($titles, $this->getLanguageService()->sL($current->getTitle()));
        }
        return implode(' > ', $titles);
    }
}
