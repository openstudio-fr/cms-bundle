<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Symfony\Maintenance;

use OpenStudio\CmsBundle\Maintenance\MaintenancePurges;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs every purge of the product, what the maintenance of a Thelia shop does
 * on `MAINTENANCE_PURGE`: for the scheduler of the application (a cron line,
 * Symfony Scheduler), once a day is enough.
 */
#[AsCommand(
    name: 'openstudio_cms:maintenance:purge',
    description: 'Lets go of the data the product keeps for a while: answers, counters, prompts, binned pages.',
)]
final class PurgeCommand extends Command
{
    public function __construct(
        private readonly MaintenancePurges $purges,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts what would go, and changes nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $reports = $this->purges->run((bool) $input->getOption('dry-run'));

        if ([] === $reports) {
            $io->note('No purge is registered: the product keeps nothing of its own in this application yet.');

            return Command::SUCCESS;
        }

        foreach ($reports as $report) {
            $io->writeln($report->line());
        }

        return Command::SUCCESS;
    }
}
