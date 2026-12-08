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

namespace Werkraum\DeeplTranslate\Translation;

use Werkraum\DeeplTranslate\DeepL\DeepLException;

interface TranslatorInterface
{
    /**
     * Translates the texts of all jobs of one page.
     *
     * @param array<array-key, TranslationJob> $jobs
     * @return array<array-key, array<array-key, string>> translations, keyed like the jobs
     * @throws DeepLException
     */
    public function translate(array $jobs, TranslationParameters $parameters, TranslationScope $scope): array;
}
