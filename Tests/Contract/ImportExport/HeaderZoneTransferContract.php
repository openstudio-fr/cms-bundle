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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Zone\HeaderZone;

/**
 * The header zone travels in the export file and comes back as the zone: hidden,
 * published as it was, with no address, found by its kind and not by an address.
 */
trait HeaderZoneTransferContract
{
    use TransfersASite;

    public function testTheZoneComesBackHiddenAndPublishedWithNoAddress(): void
    {
        $this->writtenPage('Page du site');
        $this->publishedZone('<h2>Soldes</h2><p>Bandeau aller-retour.</p>');

        $file = $this->exportedSite();

        self::assertCount(1, $this->zonesOf($file), 'The file marks the zone.');
        self::assertFalse($this->zonesOf($file)[0]['model'], 'The zone is not the model of a type.');
        $ordinary = \count($file['pages']) - 1;

        $this->emptyTheSite();
        $report = $this->import($file);

        self::assertSame([], $report->warnings());
        $zone = $this->serviceOfTheSite(HeaderZone::class)->find();
        self::assertNotNull($zone, 'The zone is found by its kind.');
        self::assertSame(HeaderZone::MODEL, $zone->model);
        self::assertSame(0, $zone->visible, 'The zone is hidden.');
        self::assertSame([$this->localeOfTheSite()], $this->serviceOfTheSite(HeaderZone::class)->publishedLocales($zone->id), 'Its published version is kept.');
        self::assertStringContainsString('Bandeau aller-retour.', $this->publishedMarkupOf($zone->id));
        self::assertNull($this->addressOf($zone->id, $this->localeOfTheSite()), 'No address written for the zone.');
        self::assertSame([], $this->rowsOfTheSite('SELECT page_id FROM cms_page_search WHERE page_id = '.$zone->id), 'The zone is not in the search.');
        self::assertSame($ordinary, $this->ordinaryPages(), 'The pages of the site are as many as before, the zone is not one.');
    }

    public function testAFileCannotPutTheZoneOnlineAsAPage(): void
    {
        $this->writtenPage('Page parente');
        $this->publishedZone('<h2>Soldes</h2><p>Bandeau visible.</p>');
        $file = $this->exportedSite();
        $this->emptyTheSite();

        $parent = array_values(array_filter($file['pages'], static fn (array $page): bool => false === $page['zone']))[0]['uid'];

        foreach ($file['pages'] as $index => $page) {
            if (true === $page['zone']) {
                $file['pages'][$index]['visible'] = true;
                $file['pages'][$index]['parent'] = $parent;
                $file['pages'][$index]['position'] = 7;
                $file['pages'][$index]['translations'][$this->localeOfTheSite()]['slug'] = 'une-adresse';
            }
        }

        $this->import($file);

        $zone = $this->serviceOfTheSite(HeaderZone::class)->find();
        self::assertNotNull($zone);
        self::assertSame(0, $zone->visible, 'Hidden whatever the file says.');
        self::assertSame(0, $zone->parent, 'At the root, under no page.');
        self::assertSame(0, $zone->position);
        self::assertNull($this->addressOf($zone->id, $this->localeOfTheSite()), 'A slug in the file gives the zone no address.');
    }

    public function testTheZoneOfTheSiteIsMatchedByItsKindAndReplacedOnlyWhenAsked(): void
    {
        $zone = $this->publishedZone('<h2>Soldes</h2><p>Premier texte.</p>');
        $file = $this->exportedSite();
        $this->publishedZone('<h2>Soldes</h2><p>Texte du site.</p>');

        $this->import($file);
        self::assertCount(1, $this->zonesOf($this->exportedSite()), 'No second zone.');
        self::assertStringContainsString('Texte du site.', $this->publishedMarkupOf($zone), 'Without the option to replace, the zone of the site is kept.');

        $this->import($file, new ImportOptions(replace: true));
        self::assertCount(1, $this->zonesOf($this->exportedSite()), 'Replaced in place, not duplicated.');
        self::assertStringContainsString('Premier texte.', $this->publishedMarkupOf($zone), 'The zone of the file replaces the one of the site.');
    }

    public function testASecondZoneInTheFileIsAnOrdinaryDraftPageWithAWarning(): void
    {
        $this->publishedZone('<h2>Soldes</h2><p>Zone du fichier.</p>');
        $file = $this->exportedSite();
        $this->emptyTheSite();

        $second = $this->zonesOf($file)[0];
        $second['uid'] = 'page-second-zone';
        $ordinary = \count($file['pages']) - 1;
        $file['pages'][] = $second;

        $report = $this->import($file);

        self::assertCount(1, $report->warnings());
        self::assertStringContainsString('another one', $report->warnings()[0]);
        self::assertCount(1, $this->zonesOf($this->exportedSite()), 'The site has one zone.');
        self::assertSame($ordinary + 1, $this->ordinaryPages(), 'The second zone is one more ordinary page.');

        $left = $this->rowsOfTheSite('SELECT c.published_at FROM cms_page p INNER JOIN cms_page_content c ON c.page_id = p.id WHERE p.model = 0 AND p.visible = 0');
        self::assertCount(1, $left);
        self::assertNull($left[0]['published_at'], 'The page left over is a draft.');
    }

    private function publishedZone(string $html): int
    {
        $zone = $this->serviceOfTheSite(HeaderZone::class)->ensure()->id;
        $writer = $this->serviceOfTheSite(CmsPageWriter::class);
        $writer->saveContent($zone, $this->localeOfTheSite(), Document::richText($html));
        $writer->publish($zone, $this->localeOfTheSite());

        return $zone;
    }

    private function publishedMarkupOf(int $page): string
    {
        return (string) $this->rowsOfTheSite(\sprintf("SELECT published_html FROM cms_page_content WHERE page_id = %d AND locale = '%s'", $page, $this->localeOfTheSite()))[0]['published_html'];
    }

    /**
     * @param array<string, mixed> $file
     *
     * @return list<array<string, mixed>>
     */
    private function zonesOf(array $file): array
    {
        return array_values(array_filter($file['pages'], static fn (array $page): bool => true === $page['zone']));
    }

    private function ordinaryPages(): int
    {
        return \count($this->rowsOfTheSite('SELECT id FROM cms_page WHERE model = 0'));
    }
}
