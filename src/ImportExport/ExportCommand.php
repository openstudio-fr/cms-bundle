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
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'openstudio_cms:export',
    description: 'Writes the pages, menus, forms and settings of the site to a file: a ZIP with the images and the documents, or a JSON file without them.',
)]
final class ExportCommand extends Command
{
    public function __construct(
        private readonly SiteExporter $exporter,
        private readonly SiteArchives $archives,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'Where to write. A name in .zip brings the images, the videos and the documents of the pages; any other name gives the JSON alone. Left out, the JSON goes to the standard output.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getArgument('file');

        if (null !== $file && 'zip' === strtolower(pathinfo($file, \PATHINFO_EXTENSION))) {
            return $this->writeArchive($file, new SymfonyStyle($input, $output));
        }

        $document = $this->exporter->export();
        $json = json_encode($document, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

        if (null === $file) {
            $output->writeln($json, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);

        if (false === file_put_contents($file, $json)) {
            $io->error(\sprintf('Could not write to "%s".', $file));

            return Command::FAILURE;
        }

        $io->success($this->written($document, $file));

        if ([] !== $document['media']) {
            $io->note(\sprintf(
                'The file names the %d image(s) the content points at, and carries none of them. A site that does not have them already takes them out of the sections, and its report names them. A name in .zip brings them.',
                \count($document['media']),
            ));
        }

        return Command::SUCCESS;
    }

    private function writeArchive(string $file, SymfonyStyle $io): int
    {
        try {
            $export = $this->exporter->exportWithFiles();
            $this->archives->write($file, $export);
        } catch (ArchiveRefusedException|\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success($this->written($export->document, $file));
        $io->text(\sprintf('With them, %d image(s), video(s) and document(s).', \count($export->files)));

        $absent = array_column(array_filter($export->document['media'], static fn (array $media): bool => !isset($media['file'])), 'file_name');

        if ([] !== $absent) {
            $io->warning(\sprintf('The files of these images are gone from this server: the export names them and does not hold them: %s', implode(', ', $absent)));
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $document
     */
    private function written(array $document, string $file): string
    {
        return \sprintf(
            '%d page(s), %d menu(s) and %d form(s) written to %s.',
            \count($document['pages']),
            \count($document['menus']),
            \count($document['forms']),
            $file,
        );
    }
}
