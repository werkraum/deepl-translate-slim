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

namespace Werkraum\DeeplTranslate\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TranslationMemoryCleanUpCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/deepl-translate-slim'];

    #[Test]
    public function translationsUnusedForMoreThanTheGivenDaysAreRemoved(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_deepl_segment');
        foreach (['old' => 31, 'recent' => 29] as $hash => $daysAgo) {
            $connection->insert('tx_deepl_segment', ['hash' => $hash, 'target_lang' => 'EN-GB', 'last_used' => time() - $daysAgo * 86400]);
        }
        $tester = new CommandTester($this->get(CommandRegistry::class)->get('deepl:memory:cleanup'));

        $tester->execute(['--days' => '30']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Removed 1 translations', $tester->getDisplay());
        self::assertSame(['recent'], $connection->select(['hash'], 'tx_deepl_segment')->fetchFirstColumn());
    }

    #[Test]
    public function anInvalidNumberOfDaysIsRejected(): void
    {
        $tester = new CommandTester($this->get(CommandRegistry::class)->get('deepl:memory:cleanup'));

        $tester->execute(['--days' => '0']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
    }
}
