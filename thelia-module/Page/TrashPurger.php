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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Maintenance\MaintenancePurge;
use OpenStudio\CmsBundle\Maintenance\PurgeReport;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\TrashRetention;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * Deletes for good the pages that have been in the bin longer than the site
 * keeps them.
 *
 * Runs from `maintenance:purge` — the command a Thelia site is already told to
 * schedule — and from a command of its own for a purge on demand.
 */
final readonly class TrashPurger implements MaintenancePurge
{
    public function __construct(
        private CmsSettings $settings,
        private PageDocumentWriter $documents,
        private PageAddresses $addresses,
        private ContentStepRows $steps,
        private PageRows $pages,
        private Transactions $transactions,
    ) {
    }

    /**
     * @return int how many pages were deleted
     */
    public function purge(?\DateTimeImmutable $now = null): int
    {
        $cutoff = TrashRetention::cutoff($this->settings->trashRetentionDays(), $now);

        if (null === $cutoff) {
            return 0;
        }

        $pages = $this->pages->binnedBefore($cutoff);

        if ([] === $pages) {
            return 0;
        }

        $this->transactions->run(function () use ($pages): void {
            // Binning a page already drops its addresses. Doing it again here
            // costs one pass and covers a page that reached the bin by another
            // route — a leftover address would route a visitor to a page that
            // no longer resolves, which is a 500 and not a 404.
            $this->addresses->removeOfPages(
                array_map(static fn (StoredPage $page): int => $page->id, $pages),
            );

            $files = [];

            foreach ($pages as $page) {
                // The rows of its documents cascade, their files do not: they
                // are removed once the deletion is committed, so a rollback
                // keeps a page whose documents still open.
                array_push($files, ...$this->documents->filesOf($page->id));

                // The steps of Undo name the page without a foreign key.
                $this->steps->removeOfContent(ContentKey::PAGE, $page->id);

                // Contents, revisions, search payload, documents and
                // translations go with the page: the foreign keys cascade.
                $this->pages->purge([$page->id]);
            }

            $this->transactions->afterCommit(fn () => $this->documents->deleteFiles($files));
        });

        return \count($pages);
    }

    /**
     * The pages the next purge is going to delete, so a caller can say what it
     * is about to do before doing it.
     *
     * @return list<StoredPage>
     */
    public function due(?\DateTimeImmutable $now = null): array
    {
        $cutoff = TrashRetention::cutoff($this->settings->trashRetentionDays(), $now);

        if (null === $cutoff) {
            return [];
        }

        return $this->pages->binnedBefore($cutoff);
    }

    /**
     * A dry run counts the pages due and deletes none, as the other purges of
     * the maintenance do.
     */
    public function purgeDue(bool $dryRun): PurgeReport
    {
        return new PurgeReport('CMS pages past their time in the bin', $dryRun ? \count($this->due()) : $this->purge(), $dryRun);
    }
}
