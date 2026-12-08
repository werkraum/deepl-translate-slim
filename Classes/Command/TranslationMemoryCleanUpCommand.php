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

namespace Werkraum\DeeplTranslate\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;

#[AsCommand(
    name: 'deepl:memory:cleanup',
    description: 'Remove translations from the translation memory that no page uses and nobody requested for a while'
)]
final class TranslationMemoryCleanUpCommand extends Command
{
    public function __construct(
        private readonly SegmentRepository $repository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(
            'A removed translation is paid for again when its text shows up again. '
            . 'Run it from time to time, e.g. as scheduler task "Execute console commands".'
        );
        $this->addOption('days', 'd', InputOption::VALUE_REQUIRED, 'Keep translations requested within this many days', '90');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = $input->getOption('days');
        if (!\is_numeric($days) || (int)$days < 1) {
            $output->writeln('<error>--days has to be a positive number</error>');
            return Command::INVALID;
        }
        if (!$this->repository->isAvailable()) {
            $output->writeln('<error>The tables of the translation memory do not exist, run the database analyzer first</error>');
            return Command::FAILURE;
        }
        $result = $this->repository->cleanUp(\time() - (int)$days * 86400);
        $output->writeln(\sprintf(
            'Removed %d translations and the usage of %d deleted pages.',
            $result['segments'],
            $result['pages']
        ));
        return Command::SUCCESS;
    }
}
