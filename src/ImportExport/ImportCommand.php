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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'openstudio_cms:import',
    description: 'Reads an export, ZIP or JSON, back into this site.',
)]
final class ImportCommand extends Command
{
    public function __construct(
        private readonly SiteImporter $importer,
        private readonly SiteArchives $archives,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'The export file to read.')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Overwrites the pages, menus and forms already here instead of leaving them alone.')
            ->addOption('with-settings', null, InputOption::VALUE_NONE, 'Applies the settings of the file: site mode, home page, 404 page, retention, cache, and the styles of the site.')
            ->addOption('allow-custom-code', null, InputOption::VALUE_NONE, 'Keeps the embeds (iframes) of the pages, which the back office keeps only for an administrator holding the custom code right. Use it only for a file you trust.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Says what the import would add, replace and leave alone, and changes nothing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getArgument('file');

        if (!is_file($file) || !is_readable($file)) {
            $io->error(\sprintf('No readable file at "%s".', $file));

            return Command::FAILURE;
        }

        $archive = null;

        try {
            $archive = SiteArchives::isArchive($file) ? $this->archives->open($file) : null;
            $document = $archive?->document() ?? SiteDocument::fromJson((string) file_get_contents($file));
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->text(\sprintf(
            'Reading an export written on %s by version %s.',
            $document->generatedAt() ?? 'an unknown date',
            $document->moduleVersion() ?? 'unknown',
        ));

        $options = new ImportOptions(
            replace: (bool) $input->getOption('replace'),
            withSettings: (bool) $input->getOption('with-settings'),
            allowCustomCode: (bool) $input->getOption('allow-custom-code'),
        );
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $report = $dryRun ? $this->importer->simulate($document, $options, $archive) : $this->importer->import($document, $options, $archive);
        } catch (ArchiveRefusedException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->listing($report->summary());

        foreach ($report->warnings() as $warning) {
            $io->warning($warning);
        }

        if ($dryRun) {
            $io->note('Nothing was changed. Run the command without --dry-run to import the file.');

            return Command::SUCCESS;
        }

        $io->success('Import done.');

        return Command::SUCCESS;
    }
}
