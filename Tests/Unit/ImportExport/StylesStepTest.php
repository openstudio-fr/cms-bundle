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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\ImportExport\Archive\ReceivedFiles;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchives;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\Step\StylesStep;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Settings\Style\ThemeSettings;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The styles of a file, published on another site, with the fonts of its archive.
 */
#[RequiresPhpExtension('zip')]
final class StylesStepTest extends TestCase
{
    private string $directory;
    private SiteFonts $fonts;
    private SiteStyles $styles;
    private StylesStep $step;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'styles-step-'.bin2hex(random_bytes(6));
        (new Filesystem())->dumpFile($this->directory.'/theme/assets/styles/variables.css', ':root { --color-base: #ff7036; --font-sans: "Poppins"; --font-roboto: "Roboto"; }');
        $stacks = new FontStacks();
        $this->fonts = new SiteFonts($this->directory.'/fonts');
        $this->styles = new SiteStyles(new InMemorySettingStore(), $stacks, $this->fonts);
        $this->step = new StylesStep($this->styles, $this->fonts, new ThemeSettings(new InMemoryFrontTheme([$this->directory.'/theme'])), $stacks);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testTheStylesOfTheFileArePublishedAndThoseOfTheSiteComeBack(): void
    {
        $this->styles->publish(StyleChoices::fromArray(['--color-base' => '#111111'], new FontStacks()));

        $report = $this->import(['--color-base' => '#222222', '--color-elsewhere' => '#333333']);

        self::assertSame(['--color-base' => '#222222'], $this->styles->choices()->values);
        self::assertSame(['--color-base' => '#111111'], $this->styles->previousChoices()?->values);
        self::assertSame(['styles' => 1], $report->replacedCounts());
        self::assertSame(['1 style(s) of the file have no place in the theme of this site: they were left out.'], $report->warnings());
    }

    public function testAFileThatSaysNothingOfTheStylesLeavesThoseOfTheSite(): void
    {
        $this->styles->publish(StyleChoices::fromArray(['--color-base' => '#111111'], new FontStacks()));

        self::assertSame([], $this->import(null)->replacedCounts());
        self::assertSame(['--color-base' => '#111111'], $this->styles->choices()->values);
    }

    public function testAFontArrivesWithItsArchiveUnderAFreeNameAndOnce(): void
    {
        $this->fontHere('Title.woff2', 'wOF2 another font');
        $archive = ['Title.woff2' => 'wOF2 the font of the file'];
        $values = ['--font-sans' => 'file:Title.woff2', '--font-roboto' => 'file:Title.woff2'];

        $report = $this->import($values, $archive);
        self::assertSame(['fonts' => 1], $report->createdCounts());
        self::assertSame(['--font-roboto' => 'file:Title-2.woff2', '--font-sans' => 'file:Title-2.woff2'], $this->styles->choices()->values);
        self::assertStringEqualsFile((string) $this->fonts->path('Title-2.woff2'), 'wOF2 the font of the file');

        $again = $this->import($values, $archive);
        self::assertSame([[], []], [$again->createdCounts(), $again->replacedCounts()], 'The same archive twice adds nothing.');
        self::assertSame(['Title-2.woff2', 'Title.woff2'], $this->fonts->all());
    }

    public function testASimulationStoresNoFont(): void
    {
        $report = $this->import(['--font-sans' => 'file:Title.woff2'], ['Title.woff2' => 'wOF2 a font'], simulated: true);

        self::assertSame(['fonts' => 1], $report->createdCounts());
        self::assertSame([], $this->fonts->all());
    }

    public function testAFontThatDoesNotArriveLeavesTheOneOfTheTheme(): void
    {
        $values = ['--font-sans' => 'file:Title.woff2', '--color-base' => '#222222'];

        foreach ([
            'is not on this site' => null,
            'was left out: its content is not the one of a WOFF2 font.' => ['Title.woff2' => '<?php echo 1;'],
        ] as $warning => $archive) {
            $report = $this->import($values, $archive);

            self::assertStringContainsString($warning, implode("\n", $report->warnings()));
            self::assertSame(['--color-base' => '#222222'], $this->styles->choices()->values);
            self::assertSame([], $this->fonts->all());
        }
    }

    public function testAFontTheSiteHasByNameServesAFileWithoutItsArchive(): void
    {
        $this->fontHere('Title.woff2', 'wOF2 the font');

        self::assertSame([], $this->import(['--font-sans' => 'file:Title.woff2'])->warnings());
        self::assertSame(['--font-sans' => 'file:Title.woff2'], $this->styles->choices()->values);
    }

    public function testAnImportTakenBackTakesItsFontsAwayAndNoOther(): void
    {
        $this->fontHere('Kept.woff2', 'wOF2 kept');
        [$document, $archive] = $this->file(['--font-sans' => 'file:Title.woff2'], ['Title.woff2' => 'wOF2 a font']);
        $files = new ReceivedFiles($archive, false);
        $this->step->import($document, new ImportReport(), $files);
        self::assertSame(['Kept.woff2', 'Title.woff2'], $this->fonts->all());

        $this->step->discard($files);

        self::assertSame(['Kept.woff2'], $this->fonts->all());
    }

    /**
     * @param ?array<string, string> $values
     * @param ?array<string, string> $fonts  content, by name; null for a file without its archive
     */
    private function import(?array $values, ?array $fonts = null, bool $simulated = false): ImportReport
    {
        [$document, $archive] = $this->file($values, $fonts);
        $report = new ImportReport();
        $this->step->import($document, $report, new ReceivedFiles($archive, $simulated));

        return $report;
    }

    /**
     * @param ?array<string, string> $values
     * @param ?array<string, string> $fonts
     *
     * @return array{SiteDocument, ?SiteArchive}
     */
    private function file(?array $values, ?array $fonts): array
    {
        $document = [
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'locales' => ['fr_FR'],
            'settings' => null === $values ? ['http_cache_ttl' => 0] : ['styles' => $values],
        ];

        if (null === $fonts) {
            return [SiteDocument::fromArray($document), null];
        }

        $path = $this->directory.'/'.bin2hex(random_bytes(6)).'.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);

        foreach ($fonts as $name => $content) {
            $zip->addFromString(SiteArchive::FONTS.$name, $content);
            $document['fonts'][] = ['name' => $name, 'file' => SiteArchive::FONTS.$name, 'sha256' => hash('sha256', $content)];
        }

        $zip->close();

        return [SiteDocument::fromArray($document), (new SiteArchives(new ArchiveLimits()))->open($path)];
    }

    private function fontHere(string $name, string $content): void
    {
        (new Filesystem())->dumpFile($this->directory.'/fonts/'.$name, $content);
    }
}
