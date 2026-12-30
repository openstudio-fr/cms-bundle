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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\ImportExport\Archive\ReceivedFiles;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\Step\CatalogueContentsStep;
use OpenStudio\CmsBundle\ImportExport\Step\ComponentsStep;
use OpenStudio\CmsBundle\ImportExport\Step\FormsStep;
use OpenStudio\CmsBundle\ImportExport\Step\MediaStep;
use OpenStudio\CmsBundle\ImportExport\Step\MenusStep;
use OpenStudio\CmsBundle\ImportExport\Step\PageDocumentsStep;
use OpenStudio\CmsBundle\ImportExport\Step\PagesStep;
use OpenStudio\CmsBundle\ImportExport\Step\PageTypesStep;
use OpenStudio\CmsBundle\ImportExport\Step\SettingsStep;
use OpenStudio\CmsBundle\ImportExport\Step\StylesStep;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use OpenStudio\CmsBundle\Partial\Definition\FormPartial;
use OpenStudio\CmsBundle\Partial\PartialCache;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * Applies an export file to this site.
 *
 * Two rules make the result predictable:
 *
 * 1. **Nothing existing is touched unless asked.** A page already at the
 *    address the file describes, a menu already carrying the code, are left
 *    alone and counted. `$replace` is what overwrites them.
 * 2. **All of it or none of it.** The whole import runs in one transaction, so
 *    a file that turns out to be broken halfway through leaves a site in the
 *    state it was, rather than half a starter kit. The files the archive
 *    brought are taken back with the rows.
 */
final readonly class SiteImporter
{
    public function __construct(
        private MediaStep $media,
        private PageTypesStep $pageTypes,
        private ComponentsStep $components,
        private PagesStep $pagesStep,
        private PageDocumentsStep $pageDocuments,
        private CatalogueContentsStep $catalogueContents,
        private MenusStep $menus,
        private FormsStep $forms,
        private SettingsStep $settingsStep,
        private StylesStep $stylesStep,
        private SectionCatalog $catalog,
        private PartialCache $partials,
        private CachePurger $httpCache,
        private PageInvalidator $pages,
        private MenuCache $menuCache,
        private Transactions $transactions,
    ) {
    }

    /**
     * @param ?SiteArchive $archive the one the document was read from, with its images and documents; null for a file alone
     */
    public function import(SiteDocument $document, ImportOptions $options, ?SiteArchive $archive = null): ImportReport
    {
        $report = $this->reportOf($document);
        $files = new ReceivedFiles($archive, false);

        try {
            $this->transactions->run(function () use ($document, $options, $report, $files): void {
                // The first effect: once the rows are there for good, no failure takes their files away.
                $this->transactions->afterCommit($files->settle(...));
                $this->write($document, $options, $report, $files);
                $this->transactions->afterCommit($this->dropWhatWasCached(...));
            });
        } catch (\Throwable $throwable) {
            $this->media->discard($files);
            $this->pageDocuments->discard($files);
            $this->stylesStep->discard($files);
            $this->catalog->reset();

            throw $throwable;
        }

        return $report;
    }

    /**
     * What the import would do, by doing it and taking it back: the same code reads the file, filters it and writes the
     * report. Nothing is left of it, neither a row nor a line in the activity log, and no cache is emptied.
     *
     * The files of the archive are read and checked, and none is stored.
     *
     * To be called outside any unit of work: the rows an outer one holds would go with it.
     */
    public function simulate(SiteDocument $document, ImportOptions $options, ?SiteArchive $archive = null): ImportReport
    {
        $report = $this->reportOf($document);
        $files = new ReceivedFiles($archive, true);

        try {
            $this->transactions->run(function () use ($document, $options, $report, $files): never {
                $this->write($document, $options, $report, $files);

                throw new SimulationDone();
            });
        } catch (SimulationDone) {
            return $report;
        } finally {
            // It was built with the components of the file.
            $this->catalog->reset();
        }
    }

    /**
     * The report, with what the file says of itself before anything is written.
     */
    private function reportOf(SiteDocument $document): ImportReport
    {
        $report = new ImportReport();

        foreach ($document->reparentedPages() as $uid) {
            $report->warn('Page "%s" refers to a parent that is not in the file: it was imported at the root of the tree.', $uid);
        }

        // A file written by 1.x holds the markup of the former editor, which
        // has no document to be read back from: the pages come in without
        // content, and everything else as before.
        if (!$document->carriesDocuments()) {
            $report->warn('This file was written by an earlier version of the module: its pages were imported without their content.');
        }

        // Blocks are no longer part of the module: a file that carries some
        // imports everything else and says what it left out.
        if ([] !== $document->blocks()) {
            $report->warn('This file holds %d block(s), which this version of the module no longer has: they were left out.', \count($document->blocks()));
        }

        return $report;
    }

    private function write(SiteDocument $document, ImportOptions $options, ImportReport $report, ReceivedFiles $files): void
    {
        $mediaMap = $this->media->map($document, $report, $files);
        $this->pageTypes->import($document, $report);
        $this->components->import($document, $options, $report, $mediaMap);
        // The catalogue the documents are checked against is built once:
        // it has to see the components just brought in.
        $this->catalog->reset();
        $this->components->reportMissing($document, $report);
        $pageIds = $this->pagesStep->import($document, $options, $report, $mediaMap, $files);
        $this->catalogueContents->import($document, $options, $report, $mediaMap);

        $this->menus->import($document, $options, $report, $pageIds);
        $this->forms->import($document, $options, $report, $pageIds);

        if ($options->withSettings) {
            $this->settingsStep->import($document, $report, $pageIds);
            $this->stylesStep->import($document, $report, $files);
        }
    }

    /**
     * Pages, menus, forms, settings: an import may change any page of the
     * site, the one case where the whole of it is dropped. The lists of pages,
     * the sitemap and the next scheduled change go with it.
     */
    private function dropWhatWasCached(): void
    {
        $this->menuCache->invalidate();
        $this->pages->listsChanged();
        $this->partials->invalidate(FormPartial::NAME);
        $this->httpCache->purge([CacheTags::SITE]);
    }
}
