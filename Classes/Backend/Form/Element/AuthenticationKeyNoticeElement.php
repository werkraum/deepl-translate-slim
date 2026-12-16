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
use Werkraum\DeeplTranslate\Backend\AuthenticationKeyNotice;

/**
 * Tells in the DeepL tab of the site configuration that the authentication key is missing
 * and where it has to be entered. The element renders no input, so nothing is saved.
 */
class AuthenticationKeyNoticeElement extends AbstractFormElement
{
    public function __construct(
        private readonly AuthenticationKeyNotice $authenticationKeyNotice,
    ) {}

    public function render(): array
    {
        $resultArray = $this->initializeResultArray();
        $resultArray['html'] = '<div class="formengine-field-item t3js-formengine-field-item">'
            . $this->authenticationKeyNotice->render('site.deepl_authentication_key_notice.afterwards')
            . '</div>';
        return $resultArray;
    }
}
