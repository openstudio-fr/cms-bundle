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

use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Document\StoredPageDocument;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Tests\Support\FontsOfATest;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A site travels with its images and the documents of its pages. Played outside any transaction of the suite: a rollback
 * is real, and so are the files.
 */
trait SiteArchiveContract
{
    use TransfersASite;

    /** The directory of the files of the media library. */
    abstract protected function mediaDirectory(): string;

    /** What an import of the settings writes. */
    private const array SETTINGS = ['site_mode', 'home_page_id', '404_page_id', 'maintenance_active', 'maintenance_allowlist', 'maintenance_page_id', 'trash_retention_days', 'http_cache_ttl', SiteStyles::CHOICES, SiteStyles::PREVIOUS_CHOICES];

    /** @var list<string> */
    private array $archives = [];

    /** @var list<string>|null */
    private ?array $filesBefore = null;

    private bool $hadDocuments = false;

    #[Before]
    protected function rememberTheFiles(): void
    {
        $this->filesBefore = null;
        $this->archives = [];
        $this->hadDocuments = is_dir($this->serviceOfTheSite(PageDocumentStorage::class)->directory());
    }

    #[After]
    protected function removeTheFilesOfTheTest(): void
    {
        foreach ([...$this->archives, ...(null === $this->filesBefore ? [] : array_diff($this->filesOnDisk(), $this->filesBefore))] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $documents = $this->serviceOfTheSite(PageDocumentStorage::class)->directory();

        // Under the media directory on some hosts, where other tests expect files only.
        if (!$this->hadDocuments && is_dir($documents)) {
            rmdir($documents);
        }
    }

    public function testASiteArrivesWithItsImagesAndItsDocuments(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $locale = $this->localeOfTheSite();
        $library = $this->serviceOfTheSite(MediaLibrary::class);
        $picture = $this->picture(10);
        $image = $library->store($this->upload($picture, 'cover.png'), 'Couverture', $locale);
        $library->describe($image->id, $locale, new MediaTexts('Couverture', 'Une facade', 'Credit'));
        $library->markDecorative($image->id, true);
        $page = $this->writtenPage('Page voyageuse', '<h1>Page voyageuse</h1><p><img src="/image-library/'.$image->id.'/full/max/0/default.png" alt=""></p>');
        $this->writeOnTheSite(\sprintf('UPDATE cms_page SET image_id = %d WHERE id = %d', $image->id, $page));
        $this->attach($page, 'Plaquette 2026.txt', 'Une plaquette', 2, new PageDocumentText('Plaquette', 'La plaquette'));
        $this->attach($page, 'Tarifs.txt', 'Des tarifs', 1);

        $archive = $this->temporaryPath();
        $export = $this->serviceOfTheSite(SiteExporter::class)->exportWithFiles();
        $this->serviceOfTheSite(SiteArchives::class)->write($archive, $export);

        // Another site: neither the page, nor the image, nor the files.
        $this->forgetThePage('Page voyageuse', $page);
        $library->delete($image->id);

        $report = $this->importArchive($archive);

        self::assertGreaterThanOrEqual(1, $report->createdCounts()['media'] ?? 0);
        self::assertSame(2, $report->createdCounts()['documents'] ?? 0);
        $this->assertNotWarned($report, 'left out');

        $id = $this->idOfThePage('Page voyageuse');
        $arrived = $library->find($this->imageOf($id));
        self::assertNotNull($arrived);
        self::assertNotSame($image->id, $arrived->id);
        self::assertSame($picture, (string) file_get_contents((string) $library->pathOf($arrived)));
        self::assertEquals(new MediaTexts('Couverture', 'Une facade', 'Credit'), $arrived->textsIn($locale));
        self::assertTrue($arrived->decorative);
        self::assertStringContainsString('/image-library/'.$arrived->id.'/', (string) $this->contentOf('Page voyageuse')['published_html']);

        $documents = $this->documentsOf($id);
        self::assertSame(['Tarifs.txt', 'Plaquette 2026.txt'], array_map(static fn (StoredPageDocument $document): string => $document->originalName, $documents));
        self::assertSame([1, 2], array_map(static fn (StoredPageDocument $document): int => $document->position, $documents));
        self::assertEquals(new PageDocumentText('Plaquette', 'La plaquette'), $documents[1]->textIn($locale));
        self::assertSame('Une plaquette', file_get_contents($this->serviceOfTheSite(PageDocumentStorage::class)->path($documents[1]->file)));
    }

    public function testTheStylesOfTheSiteArriveWithTheirFont(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $fonts = $this->serviceOfTheSite(SiteFonts::class);
        $styles = $this->serviceOfTheSite(SiteStyles::class);
        $store = $this->serviceOfTheSite(SettingStore::class);
        // An import applies every setting of the file, and no transaction takes them back here.
        $settings = array_map($store->get(...), array_combine(self::SETTINGS, self::SETTINGS));
        $font = $fonts->store($this->upload('wOF2 of the archive', 'Voyageuse.woff2'));

        try {
            $styles->publish(StyleChoices::fromArray(['--color-dark' => '#112233', '--font-sans' => 'file:'.$font], new FontStacks()));
            $archive = $this->temporaryPath();
            $this->serviceOfTheSite(SiteArchives::class)->write($archive, $this->serviceOfTheSite(SiteExporter::class)->exportWithFiles());
            self::assertSame('wOF2 of the archive', $this->entryOf($archive, 'fonts/'.$font));

            // Another site: neither the styles nor the font.
            $styles->publish(StyleChoices::none());
            FontsOfATest::remove($fonts, $font);

            $this->importArchive($archive);
            self::assertTrue($styles->isEmpty(), 'The settings of the file were not asked for.');
            self::assertFalse($fonts->has($font));

            $this->importArchive($archive, new ImportOptions(withSettings: true), simulated: true);
            self::assertTrue($styles->isEmpty(), 'A simulation publishes nothing.');
            self::assertFalse($fonts->has($font), 'Nor does it keep a font.');

            $report = $this->importArchive($archive, new ImportOptions(withSettings: true));
            self::assertSame(1, $report->replacedCounts()['styles'] ?? 0);
            self::assertSame('#112233', $styles->choices()->values['--color-dark']);
            [$arrived] = $styles->choices()->fontFiles();
            self::assertTrue($fonts->has($arrived));
        } finally {
            FontsOfATest::remove($fonts, $font, $arrived ?? $font);

            foreach ($settings as $name => $value) {
                null === $value ? $store->delete($name) : $store->set($name, $value);
            }
        }
    }

    public function testTheSameArchiveTwiceAddsNothingTheSecondTime(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        // Cleaned when it is stored: its content here is no longer the one of the archive.
        $drawing = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10"/></svg>';
        $archive = $this->archive(
            ['pages' => [$this->pageWith('Page doublée', 71, [['Notice.txt', 'documents/notice.txt', 'Une notice']])]],
            [71 => ['cover.png', $this->picture(20)], 72 => ['drawing.svg', $drawing]],
        );

        $first = $this->importArchive($archive);
        self::assertSame(['media' => 2, 'documents' => 1, 'pages' => 1], $first->createdCounts());
        $files = $this->filesOnDisk();
        $image = $this->imageOf($this->idOfThePage('Page doublée'));
        $cleaned = array_values(array_filter(array_diff($files, $this->filesBefore), static fn (string $path): bool => str_ends_with($path, '.svg')));
        self::assertCount(1, $cleaned);
        self::assertStringNotContainsString('script', (string) file_get_contents($cleaned[0]));

        $second = $this->importArchive($archive);
        self::assertSame([], $second->createdCounts());
        self::assertSame(['media' => 2, 'pages' => 1], $second->skippedCounts());
        self::assertSame($files, $this->filesOnDisk());

        // Replaced, the page keeps the same image, and has the document of the file once.
        $third = $this->importArchive($archive, new ImportOptions(replace: true));
        self::assertSame([], $third->createdCounts());
        self::assertSame(['documents' => 1, 'pages' => 1], $third->replacedCounts());
        self::assertSame($image, $this->imageOf($this->idOfThePage('Page doublée')));
        self::assertCount(1, $this->documentsOf($this->idOfThePage('Page doublée')));
        self::assertCount(\count($files), $this->filesOnDisk(), 'The file of the document replaced is gone.');

        // Without the archive, the images are known by their content.
        $alone = $this->import(json_decode((string) $this->entryOf($archive, 'site.json'), true, 512, \JSON_THROW_ON_ERROR), new ImportOptions(replace: true));
        $this->assertNotWarned($alone, 'media library');
        self::assertSame($image, $this->imageOf($this->idOfThePage('Page doublée')));
        self::assertCount(1, $this->documentsOf($this->idOfThePage('Page doublée')), 'The documents stay when the file does not bring them.');
        $this->assertWarned($alone, 'does not bring');
    }

    public function testAnImageDeletedSinceComesAgain(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $picture = $this->picture(30);
        $archive = $this->archive(['pages' => [$this->pageWith('Page rendue', 71)]], [71 => ['cover.png', $picture]]);
        $this->importArchive($archive);
        $deleted = $this->imageOf($this->idOfThePage('Page rendue'));
        $this->serviceOfTheSite(MediaLibrary::class)->delete($deleted);

        $report = $this->importArchive($archive, new ImportOptions(replace: true));

        self::assertSame(1, $report->createdCounts()['media'] ?? 0);
        $image = $this->imageOf($this->idOfThePage('Page rendue'));
        self::assertNotSame($deleted, $image);
        self::assertSame($image, $this->serviceOfTheSite(ImportedMediaRows::class)->imageOf(hash('sha256', $picture)));
    }

    public function testTheImageHereKeepsItsTexts(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $library = $this->serviceOfTheSite(MediaLibrary::class);
        $locale = $this->localeOfTheSite();
        $archive = $this->archive(['pages' => [$this->pageWith('Page décrite', 71)]], [71 => ['cover.png', $this->picture(40)]]);
        $this->importArchive($archive);
        $image = $this->imageOf($this->idOfThePage('Page décrite'));
        $library->describe($image, $locale, new MediaTexts('Titre du site'));

        $this->importArchive($archive, new ImportOptions(replace: true));

        self::assertSame('Titre du site', $library->find($image)?->textsIn($locale)->title);
    }

    public function testASimulationChecksTheFilesAndStoresNone(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $picture = $this->picture(50);
        $archive = $this->archive(
            ['pages' => [$this->pageWith('Page essayée en ZIP', 71, [['Notice.txt', 'documents/notice.txt', 'Une notice'], ['Outil.exe', 'documents/tool.txt', 'Un outil']])]],
            // Twice the same picture under two ids: one image here.
            [71 => ['cover.png', $picture], 72 => ['cover-again.png', $picture], 73 => ['trap.png', '<?php echo 1;']],
        );

        $simulated = $this->importArchive($archive, simulated: true);

        self::assertSame($this->filesBefore, $this->filesOnDisk());
        self::assertNull($this->serviceOfTheSite(ImportedMediaRows::class)->imageOf(hash('sha256', $picture)));
        self::assertSame(1, $simulated->createdCounts()['media'] ?? 0);
        self::assertSame(1, $simulated->createdCounts()['documents'] ?? 0);

        $done = $this->importArchive($archive);
        self::assertSame($done->summary(), $simulated->summary());
        self::assertSame($done->warnings(), $simulated->warnings());
    }

    public function testAnImportThatFailsLeavesNoFileBehind(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $picture = $this->picture(60);
        $archive = $this->archive(
            ['pages' => [
                $this->pageWith('Page avant la panne', 71, [['Notice.txt', 'documents/notice.txt', 'Une notice']]),
                $this->pageThatFails(),
            ]],
            [71 => ['cover.png', $picture]],
        );
        $thrown = null;

        try {
            $this->importArchive($archive);
        } catch (\Throwable $thrown) {
        }

        self::assertNotNull($thrown);
        self::assertSame($this->filesBefore, $this->filesOnDisk());
        self::assertNull($this->serviceOfTheSite(ImportedMediaRows::class)->imageOf(hash('sha256', $picture)));
        self::assertSame([], $this->rowsOfTheSite("SELECT id FROM cms_page_i18n WHERE title = 'Page avant la panne'"));
    }

    public function testAReplacementThatFailsKeepsTheDocumentsOfThePage(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $page = $this->pageWith('Page tenue en ZIP', null, [['Notice.txt', 'documents/notice.txt', 'Une notice']]);
        $this->importArchive($this->archive(['pages' => [$page]]));
        $files = $this->filesOnDisk();

        try {
            $this->importArchive($this->archive(['pages' => [$page, $this->pageThatFails()]]), new ImportOptions(replace: true));
            self::fail('The import fails.');
        } catch (\PHPUnit\Framework\AssertionFailedError $error) {
            throw $error;
        } catch (\Throwable) {
        }

        self::assertSame($files, $this->filesOnDisk());
        $this->forgetWhatIsInMemory();
        self::assertCount(1, $this->documentsOf($this->idOfThePage('Page tenue en ZIP')));
    }

    public function testAFileThatIsNotWhatItSaysIsNamedAndTheRestIsImported(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $good = $this->picture(70);
        $path = $this->archive(
            ['pages' => [$this->pageWith('Page filtrée', 71, [['Script.php', 'documents/script.txt', '<?php echo 1;'], ['Page.pdf', 'documents/page.txt', '<html></html>']])]],
            [71 => ['good.png', $good], 72 => ['trap.jpg', '<?php echo 1;'], 73 => ['truncated.png', substr($good, 0, 20)]],
            static function (array $document): array {
                $document['media'][] = ['id' => 74, 'file_name' => 'changed.png', 'file' => $document['media'][0]['file'], 'sha256' => hash('sha256', 'other')];
                $document['media'][] = ['id' => 75, 'file_name' => 'climbing.png', 'file' => 'media/../site.json', 'sha256' => hash('sha256', 'any')];
                $document['media'][] = ['id' => 76, 'file_name' => 'absent.png', 'file' => 'media/absent.png', 'sha256' => hash('sha256', 'absent')];

                return $document;
            },
        );

        $report = $this->importArchive($path);

        self::assertSame(['media' => 1, 'pages' => 1], $report->createdCounts());

        foreach (['trap.jpg', 'truncated.png', 'changed.png', 'climbing.png', 'absent.png', 'Script.php', 'Page.pdf'] as $name) {
            $this->assertWarned($report, '"'.$name.'"', 'left out');
        }

        self::assertCount(1, array_diff($this->filesOnDisk(), $this->filesBefore));
        self::assertSame([], $this->documentsOf($this->idOfThePage('Page filtrée')));
    }

    public function testTheCommandsWriteAndReadAnArchive(): void
    {
        $this->filesBefore = $this->filesOnDisk();
        $this->importArchive($this->archive(['pages' => [$this->pageWith('Page en commande', 71, [['Notice.txt', 'documents/notice.txt', 'Une notice']])]], [71 => ['cover.png', $this->picture(80)]]));
        $page = $this->idOfThePage('Page en commande');
        $archive = $this->temporaryPath().'.zip';
        $this->archives[] = $archive;
        $application = new Application(static::$kernel ?? self::fail('No kernel is booted.'));

        $export = new CommandTester($application->find('openstudio_cms:export'));
        self::assertSame(Command::SUCCESS, $export->execute(['file' => $archive]), $export->getDisplay());
        self::assertTrue(SiteArchives::isArchive($archive));
        self::assertSame([], glob($archive.'.*'));

        $image = $this->imageOf($page);
        $this->forgetThePage('Page en commande', $page);
        $this->serviceOfTheSite(MediaLibrary::class)->delete($image);

        $import = new CommandTester($application->find('openstudio_cms:import'));
        self::assertSame(Command::SUCCESS, $import->execute(['file' => $archive]), $import->getDisplay());
        self::assertGreaterThan(0, $this->imageOf($this->idOfThePage('Page en commande')));
        self::assertCount(1, $this->documentsOf($this->idOfThePage('Page en commande')));

        file_put_contents($archive, "PK\x03\x04 and nothing of a zip");
        self::assertSame(Command::FAILURE, $import->execute(['file' => $archive]));
    }

    private function importArchive(string $path, ImportOptions $options = new ImportOptions(), bool $simulated = false): ImportReport
    {
        $archive = $this->serviceOfTheSite(SiteArchives::class)->open($path);
        $importer = $this->serviceOfTheSite(SiteImporter::class);

        try {
            $document = $archive->document();

            return $simulated ? $importer->simulate($document, $options, $archive) : $importer->import($document, $options, $archive);
        } finally {
            $archive->close();
        }
    }

    /**
     * @param list<array{string, string, string}> $documents name, path in the archive, content
     *
     * @return array<string, mixed>
     */
    private function pageWith(string $title, ?int $imageId, array $documents = []): array
    {
        return [...$this->pageOfAFile($title, '<p>Bonjour</p>'), 'image_id' => $imageId, 'documents' => array_map(static fn (array $document, int $index): array => [
            'file' => $document[1],
            'sha256' => hash('sha256', $document[2]),
            'name' => $document[0],
            'position' => $index + 1,
            'translations' => [],
            // Read by archive(), ignored by an import.
            'content' => $document[2],
        ], $documents, array_keys($documents))];
    }

    /**
     * An archive as an export writes it.
     *
     * @param array<string, mixed>                                  $sections
     * @param array<int, array{string, string}>                     $media    name and content, by id
     * @param ?callable(array<string, mixed>): array<string, mixed> $change   what a hand did to the document
     */
    private function archive(array $sections, array $media = [], ?callable $change = null): string
    {
        $path = $this->temporaryPath();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $document = ['format' => ExportFormat::NAME, 'version' => ExportFormat::VERSION, 'locales' => [$this->localeOfTheSite()], ...$sections, 'media' => []];

        foreach ($media as $id => [$name, $content]) {
            $file = 'media/'.$id.'-'.$name;
            $zip->addFromString($file, $content);
            $document['media'][] = ['id' => $id, 'file_name' => $name, 'file' => $file, 'sha256' => hash('sha256', $content), 'decorative' => false, 'translations' => [$this->localeOfTheSite() => ['title' => $name, 'alt' => null, 'caption' => null]]];
        }

        foreach ($document['pages'] as $page) {
            foreach ($page['documents'] ?? [] as $attached) {
                $zip->addFromString($attached['file'], $attached['content']);
            }
        }

        $zip->addFromString('site.json', json_encode(null === $change ? $document : $change($document), \JSON_THROW_ON_ERROR));
        self::assertTrue($zip->close());

        return $path;
    }

    private function entryOf(string $archive, string $name): string|false
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($archive));

        return $zip->getFromName($name);
    }

    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cms-archive-');
        self::assertIsString($path);
        $this->archives[] = $path;

        return $path;
    }

    /** A picture no other test has: its content is what an import knows it by. */
    private function picture(int $shade): string
    {
        $image = imagecreatetruecolor(12, 9);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $shade, random_int(0, 255), random_int(0, 255)));
        imagesetpixel($image, random_int(0, 11), random_int(0, 8), (int) imagecolorallocate($image, random_int(0, 255), 0, $shade));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function upload(string $content, string $name): UploadedFile
    {
        $path = $this->temporaryPath();
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, test: true);
    }

    private function attach(int $pageId, string $name, string $content, int $position, ?PageDocumentText $text = null): void
    {
        $storage = $this->serviceOfTheSite(PageDocumentStorage::class);
        $file = $storage->nameFor($name, 'txt');
        $storage->store($this->upload($content, $name), $file);
        $this->serviceOfTheSite(PageDocuments::class)->add($pageId, $file, $name, 'text/plain', \strlen($content), $position, null === $text ? [] : [$this->localeOfTheSite() => $text]);
    }

    /**
     * @return list<StoredPageDocument>
     */
    private function documentsOf(int $pageId): array
    {
        return $this->serviceOfTheSite(PageDocuments::class)->ofPage($pageId);
    }

    private function imageOf(int $pageId): int
    {
        return (int) $this->rowsOfTheSite('SELECT image_id FROM cms_page WHERE id = '.$pageId)[0]['image_id'];
    }

    /** Takes one page and its documents away, the rest of the site staying. */
    private function forgetThePage(string $title, int $pageId): void
    {
        foreach ($this->documentsOf($pageId) as $document) {
            $this->serviceOfTheSite(PageDocumentStorage::class)->delete($document->file);
        }

        foreach (['cms_page_search', 'cms_page_revision', 'cms_page_content'] as $table) {
            $this->writeOnTheSite(\sprintf('DELETE FROM %s WHERE page_id = %d', $table, $pageId));
        }

        $this->writeOnTheSite('DELETE FROM cms_page WHERE id = '.$pageId);
        $this->forgetTheAddressesOf($pageId);
        $this->forgetWhatIsInMemory();
        self::assertSame([], $this->rowsOfTheSite(\sprintf("SELECT id FROM cms_page_i18n WHERE title = '%s'", $title)));
    }

    abstract protected function forgetTheAddressesOf(int $pageId): void;

    /**
     * The stored files of the library and of the documents of pages.
     *
     * @return list<string>
     */
    private function filesOnDisk(): array
    {
        $files = [];

        foreach ([rtrim($this->mediaDirectory(), '/'), rtrim($this->serviceOfTheSite(PageDocumentStorage::class)->directory(), '/')] as $directory) {
            foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
                if (is_file($directory.'/'.$name)) {
                    $files[] = $directory.'/'.$name;
                }
            }
        }

        sort($files);

        return array_values(array_unique($files));
    }
}
