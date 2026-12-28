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
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;

/**
 * The components the site made travel with its export, before the pages made
 * of them, and are checked again on the way in.
 */
trait SiteComponentTransferContract
{
    use TransfersASite;

    public function testAKeptComponentLeavesWithTheExportAndComesBackBeforeItsPages(): void
    {
        $repository = $this->serviceOfTheSite(SiteComponentRepository::class);
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component(css: '.plan { padding: 1rem; }')), SiteComponentRepository::STATUS_READY);
        // A prototype, made from a page: it leaves too, marked as such, since
        // a page of the export may hold it.
        $prototype = PriceTable::component();
        $repository->save((new SiteComponentValidator())->validate(new SiteComponent('Prototyped', $prototype->label, $prototype->description, $prototype->props, $prototype->sample, $prototype->template)), SiteComponentRepository::STATUS_DRAFT);
        $page = $this->writtenPage('Nos tarifs', published: false);
        $this->serviceOfTheSite(CmsPageWriter::class)->saveContent($page, $this->localeOfTheSite(), new Document([new Section('plans', 'Site:PriceTable', ['plans' => [['name' => 'Studio', 'price' => '40 €']]])]));

        $export = $this->exportedSite();

        self::assertSame(['PriceTable', 'Prototyped'], array_column($export['components'], 'code'), 'What is kept leaves, the prototypes too.');
        self::assertSame(['ready', 'draft'], array_column($export['components'], 'status'), 'A prototype is marked as such.');
        self::assertLessThan(array_search('pages', array_keys($export), true), array_search('components', array_keys($export), true), 'The components come before the pages made of them.');

        $this->forgetTheComponents('PriceTable', 'Prototyped');

        $report = $this->import($export);

        self::assertSame(2, $report->createdCounts()['components'] ?? 0);
        self::assertSame([], $report->warnings());
        self::assertSame('.plan { padding: 1rem; }', $repository->find('PriceTable')?->css);
        self::assertSame(SiteComponentRepository::STATUS_READY, $repository->status('PriceTable'));
        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $repository->status('Prototyped'), 'A prototype comes back as a prototype.');

        $again = $this->import($export);
        self::assertSame(2, $again->skippedCounts()['components'] ?? 0, 'The same components are left alone.');
        self::assertSame([], $again->warnings());
    }

    public function testTheMarkOfAGeneratedComponentTravelsWithIt(): void
    {
        $repository = $this->serviceOfTheSite(SiteComponentRepository::class);
        $mark = '{"ai_generated":true,"usage":"openstudio_cms.component","model":"fake-model","generated_at":"2026-10-28T10:00:00+00:00","log_id":1}';
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component())->withProvenance($mark), SiteComponentRepository::STATUS_READY);

        $export = $this->exportedSite();
        self::assertSame($mark, $export['components'][0]['provenance']);

        $this->forgetTheComponents('PriceTable');
        $this->import($export);

        self::assertSame($mark, $repository->find('PriceTable')?->provenance);
    }

    public function testAMarkOfAComponentThatIsNotOneTheCoreWroteIsLeftOut(): void
    {
        $repository = $this->serviceOfTheSite(SiteComponentRepository::class);
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component()), SiteComponentRepository::STATUS_READY);

        $json = $this->exportedSite();
        $json['components'][0]['provenance'] = '{"ai_generated":true,"usage":"x","model":"<script>alert(1)</script>"}';
        $this->forgetTheComponents('PriceTable');
        $this->import($json);

        $component = $repository->find('PriceTable');
        self::assertNotNull($component);
        self::assertNull($component->provenance, 'A mark missing a field of the core is not one.');
    }

    public function testAComponentTheSiteRefusesIsLeftOutAndAPageMadeOfAMissingOneIsSaidSo(): void
    {
        $locale = $this->localeOfTheSite();
        $document = json_encode(['version' => 1, 'sections' => [['id' => 'x', 'component' => 'Site:Ghost', 'props' => []]]], \JSON_THROW_ON_ERROR);
        $component = PriceTable::component('{% include "base.html.twig" %}');
        $page = $this->pageOfAFile('Page fantôme', '<div></div>');
        $page['contents'][$locale]['draft_document'] = $document;

        $report = $this->import([
            'components' => [['code' => $component->code, 'label' => $component->label, 'description' => $component->description, 'props' => $component->props, 'sample' => $component->sample, 'template' => $component->template, 'css' => $component->css]],
            'pages' => [$page],
        ]);
        $warnings = implode("\n", $report->warnings());

        self::assertNull($this->serviceOfTheSite(SiteComponentRepository::class)->find('PriceTable'), 'A file is no reason to trust a template.');
        self::assertStringContainsString('The component "PriceTable" was left out', $warnings);
        self::assertStringContainsString('"Site:Ghost"', $warnings);
    }

    private function forgetTheComponents(string ...$codes): void
    {
        $this->writeOnTheSite(\sprintf("DELETE FROM cms_component WHERE code IN ('%s')", implode("', '", $codes)));
        $this->forgetWhatIsInMemory();
    }
}
