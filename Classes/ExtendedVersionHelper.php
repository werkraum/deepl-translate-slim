<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

#[Autoconfigure(public: true)]
class ExtendedVersionHelper
{
    public function __construct(
        protected ViewFactoryInterface $viewFactory
    ) {
    }

    public function render(): string
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: ['EXT:wr_deepl_translate/Resources/Private/Templates/'],
            request: $request instanceof ServerRequestInterface ? $request : null,
        ));
        return $view->render('ExtendedVersion');
    }
}
