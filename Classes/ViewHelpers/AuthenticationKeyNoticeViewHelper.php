<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use Werkraum\DeeplTranslate\Backend\AuthenticationKeyNotice;

/**
 * Renders the notice about the missing DeepL authentication key in backend modules, nothing when the key is set
 *
 *     <deepl:authenticationKeyNotice />
 */
class AuthenticationKeyNoticeViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(
        protected AuthenticationKeyNotice $authenticationKeyNotice
    ) {}

    public function render(): string
    {
        return $this->authenticationKeyNotice->render();
    }
}
