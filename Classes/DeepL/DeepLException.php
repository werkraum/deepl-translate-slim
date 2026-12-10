<?php
/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\DeepL;

class DeepLException extends \Exception
{
    /**
     * HTTP status of DeepL when the character limit of the account is reached.
     */
    public const QUOTA_EXCEEDED = 456;

    /**
     * @var string
     */
    protected $detail = '';

    /**
     * @return string
     */
    public function getDetail()
    {
        return $this->detail;
    }

    /**
     * @param string $detail
     */
    public function setDetail($detail): void
    {
        $this->detail = $detail;
    }

    public function isQuotaExceeded(): bool
    {
        return $this->getCode() === self::QUOTA_EXCEEDED;
    }
}
