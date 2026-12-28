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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

use OpenStudio\CmsBundle\ImportExport\ExportCommand;
use OpenStudio\CmsBundle\ImportExport\ImportCommand;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A site leaves by one command and comes back by the other, under the names the application answers to.
 */
trait TransferCommandsContract
{
    use TransfersASite;

    public function testASiteLeavesByACommandAndComesBackByTheOther(): void
    {
        $this->writtenPage('Page par commande', '<h1>Page par commande</h1>');
        $file = $this->temporaryFile();

        $export = new CommandTester($this->command('openstudio_cms:export'));

        self::assertSame(Command::SUCCESS, $export->execute(['file' => $file]));
        self::assertStringContainsString('1 page(s)', $export->getDisplay());

        $this->emptyTheSite();
        $import = new CommandTester($this->command('openstudio_cms:import'));

        self::assertSame(Command::SUCCESS, $import->execute(['file' => $file]));
        self::assertStringNotContainsString('Nothing was changed', $import->getDisplay());
        self::assertStringContainsString('Import done.', $import->getDisplay());
        self::assertStringContainsString('Page par commande', (string) $this->contentOf('Page par commande')['published_html']);

        // The options are the ones the importer is given.
        $this->writeOnTheSite("UPDATE cms_page_content SET published_html = '<p>Du site</p>'");
        $this->forgetWhatIsInMemory();
        $import->execute(['file' => $file]);
        self::assertSame('<p>Du site</p>', $this->contentOf('Page par commande')['published_html'], 'A page already here is left alone.');
        $import->execute(['file' => $file, '--replace' => true]);
        self::assertStringContainsString('Page par commande', (string) $this->contentOf('Page par commande')['published_html']);
    }

    public function testWithNoFileTheExportGoesToTheOutput(): void
    {
        $export = new CommandTester($this->command('openstudio_cms:export'));
        $export->execute([]);

        self::assertSame('thelia-cms', json_decode($export->getDisplay(), true, 512, \JSON_THROW_ON_ERROR)['format']);
    }

    public function testAFileThatIsNotAnExportIsRefused(): void
    {
        $file = $this->temporaryFile();
        file_put_contents($file, '{"format":"other"}');
        $import = new CommandTester($this->command('openstudio_cms:import'));

        self::assertSame(Command::FAILURE, $import->execute(['file' => $file]));
        self::assertSame(Command::FAILURE, $import->execute(['file' => $file.'-missing']));
    }

    protected function command(string $name): Command
    {
        $command = (new Application(static::$kernel ?? self::fail('No kernel is booted.')))->find($name);
        $command = $command instanceof \Symfony\Component\Console\Command\LazyCommand ? $command->getCommand() : $command;
        self::assertContains($command::class, [ExportCommand::class, ImportCommand::class]);

        return $command;
    }

    private function temporaryFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'cms-transfer-');
        self::assertIsString($file);
        register_shutdown_function(static fn (): bool => is_file($file) && unlink($file));

        return $file;
    }
}
