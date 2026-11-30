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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\TranslatedPageContent;

/**
 * The pages whose draft in a language was written from a draft that changed
 * since: what the list of pages and the dashboard tell.
 *
 * One query reads the translated rows with the draft of their source, and the
 * words are compared in PHP: a fingerprint of words cannot be computed in SQL,
 * and the cost does not grow with the number of pages in statements, only in
 * the size of the drafts read. A page in the bin and the model of a page type
 * are not pages of the site and are left out, as everywhere pages are read.
 */
final readonly class StalePages
{
    public function __construct(
        private TranslationFreshness $freshness,
        private PageReportRows $pages,
    ) {
    }

    /**
     * @param list<int> $pageIds the pages of the list, whose translation in this language is looked at
     *
     * @return array<int, true> keyed by page id
     */
    public function ids(string $locale, array $pageIds): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $stale = [];

        foreach ($this->pages->translatedWithSource($locale, $pageIds) as $row) {
            if ($this->isStale($row)) {
                $stale[$row->pageId] = true;
            }
        }

        return $stale;
    }

    /**
     * @return array<string, int> the number of pages to translate again, by locale
     */
    public function counts(): array
    {
        $counts = [];

        foreach ($this->pages->translatedWithSource(null, null) as $row) {
            if ($this->isStale($row)) {
                $counts[$row->locale] = ($counts[$row->locale] ?? 0) + 1;
            }
        }

        return $counts;
    }

    private function isStale(TranslatedPageContent $row): bool
    {
        $recorded = TranslationFreshness::decode($row->sourceFingerprint);
        $source = Document::fromJson($row->sourceDraft);

        if (null === $recorded || null === $source) {
            return false;
        }

        return $this->freshness->compare(
            $row->translatedFrom,
            $recorded,
            $this->freshness->source($source, $row->sourceHeader),
            TranslationFreshness::decodeHeader($row->sourceFingerprint),
        )->isStale();
    }
}
