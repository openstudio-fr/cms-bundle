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

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A simulated import says what the import does, and leaves nothing. Played outside any transaction of the suite, so
 * that the rollback is real.
 */
trait ImportSimulationContract
{
    use TransfersASite;

    /**
     * The rows of the host itself an import may write: the addresses, the settings, the activity log, the profiles.
     *
     * @return array<string, mixed>
     */
    abstract protected function whatTheHostKeeps(): array;

    public function testASimulationLeavesTheSiteAsItWasInItsTablesAndInItsMemory(): void
    {
        $this->import(['pages' => [$this->pageOfAFile('Page tenue', '<p>Du site</p>')]]);
        $settings = $this->serviceOfTheSite(CmsSettings::class);
        $home = $settings->homePageId();
        $before = $this->everything();

        $report = $this->serviceOfTheSite(SiteImporter::class)->simulate($this->file(), new ImportOptions(replace: true, withSettings: true));

        self::assertSame(1, $report->replacedCounts()['pages'] ?? 0, 'The simulation wrote its report by doing the work.');
        self::assertSame(1, $report->createdCounts()['settings'] ?? 0);
        self::assertSame($before, $this->everything());
        self::assertSame($home, $settings->homePageId(), 'A setting is read again from the table.');
        self::assertFalse($this->serviceOfTheSite(PageTypeRepository::class)->details('simulated-type')->isTemplate());
        self::assertArrayNotHasKey(PriceTable::component()->name(), $this->serviceOfTheSite(SectionCatalog::class)->all(), 'The catalogue forgets the component of the file.');
    }

    public function testTheImportThatFollowsGivesTheSameReport(): void
    {
        $this->import(['pages' => [$this->pageOfAFile('Page tenue', '<p>Du site</p>')]]);
        $importer = $this->serviceOfTheSite(SiteImporter::class);

        foreach ([new ImportOptions(), new ImportOptions(replace: true)] as $options) {
            $simulated = $importer->simulate($this->file(), $options);
            $done = $importer->import($this->file(), $options);

            self::assertNotSame([], $simulated->summary());
            self::assertSame($done->summary(), $simulated->summary());
            self::assertSame($done->warnings(), $simulated->warnings());
        }
    }

    public function testTheCommandSimulatesWhenAskedTo(): void
    {
        $before = $this->everything();
        $path = tempnam(sys_get_temp_dir(), 'cms-simulation-');
        self::assertIsString($path);
        file_put_contents($path, json_encode(['format' => ExportFormat::NAME, 'version' => ExportFormat::VERSION, 'locales' => [$this->localeOfTheSite()], 'pages' => [$this->pageOfAFile('Page essayée', '<p>Bonjour</p>')]], \JSON_THROW_ON_ERROR));

        try {
            $command = new CommandTester((new Application(static::$kernel ?? self::fail('No kernel is booted.')))->find('openstudio_cms:import'));

            self::assertSame(Command::SUCCESS, $command->execute(['file' => $path, '--dry-run' => true]));
        } finally {
            unlink($path);
        }

        self::assertStringContainsString('pages: 1 created', $command->getDisplay());
        self::assertStringContainsString('Nothing was changed', $command->getDisplay());
        self::assertStringNotContainsString('Import done', $command->getDisplay());
        self::assertSame($before, $this->everything());
    }

    public function testAFileTheSimulationFailsOnFailsAsTheImportDoes(): void
    {
        $before = $this->everything();
        $file = SiteDocument::fromArray(['format' => ExportFormat::NAME, 'version' => ExportFormat::VERSION, 'locales' => [$this->localeOfTheSite()], 'pages' => [
            $this->pageOfAFile('Page avant la panne', '<p>Bonjour</p>'),
            $this->pageThatFails(),
        ]]);

        $thrown = null;

        try {
            $this->serviceOfTheSite(SiteImporter::class)->simulate($file, new ImportOptions());
        } catch (\Throwable $thrown) {
        }

        self::assertNotNull($thrown);
        $this->forgetWhatIsInMemory();
        self::assertSame($before, $this->everything());
    }

    private function file(): SiteDocument
    {
        $component = PriceTable::component();
        $locale = $this->localeOfTheSite();
        $home = $this->pageOfAFile('Page simulée', '<p>Bonjour</p><script>alert(1)</script>');

        return SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'locales' => [$locale],
            'page_types' => [['code' => 'simulated-type', 'brief' => 'Une page simulée.', 'fields' => [], 'translations' => [$locale => ['title' => 'Simulée']]]],
            'components' => [['code' => $component->code, 'label' => $component->label, 'description' => $component->description, 'props' => $component->props, 'sample' => $component->sample, 'template' => $component->template, 'css' => $component->css]],
            'pages' => [$this->pageOfAFile('Page tenue', '<p>Du fichier</p>'), [...$home, 'tag' => 'Étiquette simulée']],
            'menus' => [['code' => 'simulated-menu', 'translations' => [$locale => ['title' => 'Simulé']], 'items' => [
                ['uid' => 'item-1', 'parent' => null, 'position' => 1, 'target_type' => 'page', 'target' => $home['uid'], 'translations' => [$locale => ['label' => 'Simulée']]],
            ]]],
            'forms' => [['code' => 'simulated-form', 'active' => true, 'recipients' => 'ventes@example.com', 'store_submissions' => true, 'retention_days' => 30, 'translations' => [], 'fields' => []]],
            'settings' => ['site_mode' => 'vitrine', 'home_page' => $home['uid']],
        ]);
    }

    /**
     * Every row of the product and of the host an import may touch.
     *
     * @return array<string, mixed>
     */
    private function everything(): array
    {
        $rows = $this->whatTheHostKeeps();

        foreach ($this->rowsOfTheSite("SHOW TABLES LIKE 'cms\\_%'") as $table) {
            $name = (string) current($table);
            $rows[$name] = $this->rowsOfTheSite('SELECT * FROM '.$name.' ORDER BY 1, 2');
        }

        self::assertArrayHasKey('cms_page', $rows);

        return $rows;
    }
}
