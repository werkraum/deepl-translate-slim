<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Backend;

use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Tells backend users that the DeepL authentication key is missing, where it has to be entered
 * and that the Admin API key of DeepL Translate Pro does not replace it.
 */
class AuthenticationKeyNotice
{
    private const LL = 'LLL:EXT:wr_deepl_translate/Resources/Private/Language/locallang.xlf:';

    /**
     * "Admin Tools > Settings" in TYPO3 v13, "System > Settings" in v14, which keeps the v13 identifier as alias
     */
    private const SETTINGS_MODULE = 'tools_toolssettings';

    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly ModuleProvider $moduleProvider,
        private readonly UriBuilder $uriBuilder,
        private readonly IconFactory $iconFactory,
    ) {}

    public function isKeyMissing(): bool
    {
        // Same check as DisplayCond, which hides the DeepL fields of the site configuration
        return empty($this->extensionConfiguration->get('wr_deepl_translate', 'authenticationKey'));
    }

    /**
     * The notice as callout, or an empty string when the key is set
     *
     * @param string $closingLabel Key in locallang.xlf of a last paragraph, e.g. what appears once the key is set
     */
    public function render(string $closingLabel = ''): string
    {
        if (!$this->isKeyMissing()) {
            return '';
        }
        $icon = $this->iconFactory->getIcon(ContextualFeedbackSeverity::WARNING->getIconIdentifier(), IconSize::SMALL)->render();
        return '<div class="callout callout-warning">'
                . '<div class="callout-icon"><span class="icon-emphasized">' . $icon . '</span></div>'
                . '<div class="callout-content">'
                    . '<div class="callout-title">' . htmlspecialchars($this->getLanguageService()->sL(self::LL . 'authentication_key_notice.title')) . '</div>'
                    . '<div class="callout-body">' . $this->renderBody($closingLabel) . '</div>'
                . '</div>'
            . '</div>';
    }

    /**
     * The paragraphs of the notice without the callout, e.g. for the message of a report
     */
    public function renderBody(string $closingLabel = ''): string
    {
        $languageService = $this->getLanguageService();

        $settingsModule = $this->getSettingsModule();
        $settingsPath = htmlspecialchars($this->getSettingsPath());
        if ($settingsModule !== null && $this->getBackendUser()?->isSystemMaintainer()) {
            $uri = (string)$this->uriBuilder->buildUriFromRoute($settingsModule->getIdentifier());
            $settingsPath = '<a href="' . htmlspecialchars($uri) . '">' . $settingsPath . '</a>';
        }

        $paragraphs = [
            sprintf(htmlspecialchars($languageService->sL(self::LL . 'authentication_key_notice.where')), $settingsPath),
            htmlspecialchars($languageService->sL(self::LL . 'authentication_key_notice.account')),
        ];
        if (ExtensionManagementUtility::isLoaded('deepl_translate_pro')) {
            $paragraphs[] = htmlspecialchars($languageService->sL(self::LL . 'authentication_key_notice.admin_key'));
        }
        if ($closingLabel !== '') {
            $paragraphs[] = htmlspecialchars($languageService->sL(self::LL . $closingLabel));
        }
        return '<p>' . implode('</p><p>', $paragraphs) . '</p>';
    }

    /**
     * The menu path of the settings module as the backend shows it, e.g. "System > Settings"
     */
    public function getSettingsPath(): string
    {
        $module = $this->getSettingsModule();
        if ($module === null) {
            return $this->getLanguageService()->sL(self::LL . 'authentication_key_notice.settings_module');
        }
        $titles = [];
        for ($current = $module; $current !== null; $current = $current->getParentModule()) {
            array_unshift($titles, $this->getLanguageService()->sL($current->getTitle()));
        }
        return implode(' > ', $titles);
    }

    private function getSettingsModule(): ?ModuleInterface
    {
        if (!$this->moduleProvider->isModuleRegistered(self::SETTINGS_MODULE)) {
            return null;
        }
        return $this->moduleProvider->getModule(self::SETTINGS_MODULE, null, false);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'] ?? null;
    }
}
