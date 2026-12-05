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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Storage\ChangedPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentDocuments;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PublishedPageHtml;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\TranslatedPageContent;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;
use OpenStudio\CmsBundle\Partial\Catalogue\TreeOrder;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The reports over the pages held in memory, over the pages and the contents of the doubles. A text is looked for the
 * way the column does (no case, no accent), the tree of the pickable pages is worked out the way TreeOrder does it in SQL.
 */
final class InMemoryPageReportRows implements PageReportRows
{
    public function __construct(
        private readonly InMemoryPageRows $pages,
        private readonly InMemoryPageContentRows $contents,
        private readonly Languages $languages,
    ) {
    }

    public function documentsHolding(string $text): array
    {
        $needle = GeneralCollation::fold($text);

        return array_map(
            static fn (StoredPageContent $row): PageContentDocuments => new PageContentDocuments($row->pageId, $row->locale, $row->draftDocument, $row->publishedDocument),
            array_values(array_filter($this->outOfTheBin(), static fn (StoredPageContent $row): bool => self::holds($row->draftDocument, $needle) || self::holds($row->publishedDocument, $needle))),
        );
    }

    public function documents(): array
    {
        return array_map(
            static fn (StoredPageContent $row): PageContentDocuments => new PageContentDocuments($row->pageId, $row->locale, $row->draftDocument, $row->publishedDocument),
            $this->outOfTheBin(),
        );
    }

    public function contentsOutOfTheBin(): array
    {
        return $this->outOfTheBin();
    }

    public function publishedHtmlHolding(array $words): array
    {
        $needles = array_map(GeneralCollation::fold(...), $words);
        $found = [];

        foreach ($this->outOfTheBin() as $row) {
            if (null === $row->publishedAt || null === $row->publishedHtml) {
                continue;
            }

            foreach ($needles as $needle) {
                if (self::holds($row->publishedHtml, $needle)) {
                    $found[] = new PublishedPageHtml($row->pageId, $row->locale, $row->publishedHtml);

                    break;
                }
            }
        }

        return $found;
    }

    public function publishedHtmlWithImagesOrLinks(\DateTimeInterface $now, int $offset, int $limit): array
    {
        $instant = StoredTime::of($now);
        $found = [];

        foreach ($this->contents->all() as $row) {
            $page = $this->pages->find($row->pageId);

            if (null === $page || null === $row->publishedAt || null === $row->publishedHtml || !(self::holds($row->publishedHtml, '<img') || self::holds($row->publishedHtml, '<a'))) {
                continue;
            }

            if (null !== $page->deletedAt || 1 !== $page->visible || 0 !== $page->model) {
                continue;
            }

            if ((null !== $page->publishAt && StoredTime::of($page->publishAt) > $instant) || (null !== $page->unpublishAt && StoredTime::of($page->unpublishAt) <= $instant)) {
                continue;
            }

            $found[] = new PublishedPageHtml($row->pageId, $row->locale, $row->publishedHtml);
        }

        return \array_slice($found, max(0, $offset), max(0, $limit));
    }

    public function translatedWithSource(?string $locale, ?array $pageIds): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $translated = [];

        foreach ($this->contents->all() as $row) {
            $page = $this->pages->find($row->pageId);

            if (null === $page || null !== $page->deletedAt || 0 !== $page->model || null === $row->translatedFrom || null === $row->sourceFingerprint) {
                continue;
            }

            if ((null !== $locale && $row->locale !== $locale) || (null !== $pageIds && !\in_array($row->pageId, $pageIds, true))) {
                continue;
            }

            $source = $this->contents->find($row->pageId, $row->translatedFrom);

            if (null === $source || null === $source->draftDocument) {
                continue;
            }

            $texts = $this->pages->textsIn($row->pageId, $row->translatedFrom);
            $translated[] = new TranslatedPageContent($row->pageId, $row->locale, $row->translatedFrom, $row->sourceFingerprint, $source->draftDocument, [
                'title' => $texts->title,
                'chapo' => $texts->chapo,
                'description' => $texts->description,
                'og_title' => $texts->ogTitle,
                'og_description' => $texts->ogDescription,
            ]);
        }

        return $translated;
    }

    public function publishedPageCount(): int
    {
        return \count(array_unique(array_map(static fn (StoredPageContent $row): int => $row->pageId, $this->publishedRows())));
    }

    public function publishedCountsByLocale(): array
    {
        $counts = [];

        foreach ($this->publishedRows() as $row) {
            $counts[$row->locale] = ($counts[$row->locale] ?? 0) + 1;
        }

        return $counts;
    }

    public function lastChanged(string $locale, int $limit): array
    {
        $pages = array_filter($this->pages->all(), static fn (StoredPage $page): bool => null === $page->deletedAt && 0 === $page->model);
        // The pages that were never written come last when the order is descending, as a null date does in SQL.
        usort($pages, static fn (StoredPage $one, StoredPage $other): int => [null === $other->updatedAt ? 0 : 1, $other->updatedAt?->format(StoredTime::FORMAT), $other->id] <=> [null === $one->updatedAt ? 0 : 1, $one->updatedAt?->format(StoredTime::FORMAT), $one->id]);

        return array_map(
            fn (StoredPage $page): ChangedPage => new ChangedPage($page->id, $this->pages->textsIn($page->id, $locale)->title, $page->updatedAt),
            \array_slice($pages, 0, max(0, $limit)),
        );
    }

    public function pickable(string $text, string $locale, array $leftOut, int $limit): array
    {
        return \array_slice($this->matching($text, $locale, $leftOut), 0, max(0, $limit));
    }

    public function countPickable(string $text, string $locale, array $leftOut): int
    {
        return \count($this->matching($text, $locale, $leftOut));
    }

    public function pickablePage(int $id, string $locale): ?PickableItem
    {
        $page = $this->pages->find($id);

        return null === $page || 0 !== $page->model ? null : $this->tree($locale)[$id]['item'];
    }

    /**
     * @param list<int> $leftOut
     *
     * @return list<PickableItem>
     */
    private function matching(string $text, string $locale, array $leftOut): array
    {
        $needle = GeneralCollation::fold($text);
        $kept = [];

        foreach ($this->tree($locale) as $id => $node) {
            $page = $this->pages->all()[$id];

            if (0 === $page->model && null === $page->deletedAt && !\in_array($id, $leftOut, true) && str_contains(GeneralCollation::fold($node['searched']), $needle)) {
                $kept[$id] = $node;
            }
        }

        uasort($kept, static fn (array $one, array $other): int => strcmp($one['sort_key'], $other['sort_key']) ?: $one['id'] <=> $other['id']);

        return array_values(array_map(static fn (array $node): PickableItem => $node['item'], $kept));
    }

    /**
     * The tree of TreeOrder::with() for a language: for each page its place in the order, the titles above it and the
     * item the picker shows.
     *
     * @return array<int, array{id: int, sort_key: string, searched: string, item: PickableItem}>
     */
    private function tree(string $locale): array
    {
        $nodes = [];

        foreach ($this->pages->all() as $id => $page) {
            $nodes[$id] = ['page' => $page] + $this->named($id, $locale);
        }

        $byParent = [];

        foreach ($nodes as $id => $node) {
            $byParent[$node['page']->parent][] = $id;
        }

        $ranks = [];

        foreach ($byParent as $ids) {
            usort($ids, static fn (int $one, int $other): int => [$nodes[$one]['page']->position, '' === $nodes[$one]['plain'] ? 1 : 0, GeneralCollation::fold($nodes[$one]['plain']), $one] <=> [$nodes[$other]['page']->position, '' === $nodes[$other]['plain'] ? 1 : 0, GeneralCollation::fold($nodes[$other]['plain']), $other]);

            foreach ($ids as $rank => $id) {
                $ranks[$id] = $rank + 1;
            }
        }

        $tree = [];

        foreach ($nodes as $id => $node) {
            $above = [];
            $chain = [$id];
            $current = $node;

            // Up to the root, or until a parent the table does not hold, and never deeper than the SQL goes.
            for ($distance = 1; 0 !== $current['page']->parent && $distance < 33 && isset($nodes[$current['page']->parent]); ++$distance) {
                $current = $nodes[$current['page']->parent];
                $above[] = $current;
                $chain[] = $current['page']->id;
            }

            $above = array_reverse($above);
            $trail = [] === $above ? null : implode(TreeOrder::SEPARATOR, array_column($above, 'shown'));
            $plainTrail = [] === $above ? null : implode(TreeOrder::SEPARATOR, array_column($above, 'plain'));
            $tree[$id] = [
                'id' => $id,
                'sort_key' => implode('.', array_map(static fn (int $chained): string => str_pad((string) $ranks[$chained], 6, '0', \STR_PAD_LEFT), array_reverse($chain))),
                'searched' => implode(TreeOrder::SEPARATOR, array_filter([$plainTrail, $node['plain']], static fn (?string $part): bool => null !== $part)),
                'item' => new PickableItem($id, TreeOrder::name($node['shown'], $trail), 1 === $node['page']->visible, null !== $node['page']->deletedAt, $node['shown'], $trail),
            ];
        }

        return $tree;
    }

    /**
     * What `TreeOrder` names a page in a language: its title, else the first title it has in another language (the
     * default one first, then by code) with that code after it, else its number.
     *
     * @return array{shown: string, plain: string}
     */
    private function named(int $id, string $locale): array
    {
        $own = trim((string) $this->pages->textsIn($id, $locale)->title, ' ');

        if ('' !== $own) {
            return ['shown' => $own, 'plain' => $own];
        }

        $others = array_filter($this->pages->textsOf($id), static fn ($texts): bool => '' !== trim((string) $texts->title, ' '));
        $default = $this->languages->default()->locale;
        uksort($others, static fn (string $one, string $other): int => [$one === $default ? 0 : 1, GeneralCollation::fold($one)] <=> [$other === $default ? 0 : 1, GeneralCollation::fold($other)]);

        foreach ($others as $otherLocale => $texts) {
            return ['shown' => trim((string) $texts->title, ' ').' ['.substr((string) $otherLocale, 0, 2).']', 'plain' => (string) $texts->title];
        }

        return ['shown' => '#'.$id, 'plain' => ''];
    }

    /**
     * @return list<StoredPageContent> the rows of the pages out of the bin
     */
    private function outOfTheBin(): array
    {
        return array_values(array_filter($this->contents->all(), fn (StoredPageContent $row): bool => null === $this->pages->find($row->pageId)?->deletedAt && null !== $this->pages->find($row->pageId)));
    }

    /**
     * @return list<StoredPageContent> the rows with a publication date of the live ordinary pages
     */
    private function publishedRows(): array
    {
        return array_values(array_filter($this->contents->all(), function (StoredPageContent $row): bool {
            $page = $this->pages->find($row->pageId);

            return null !== $page && null === $page->deletedAt && 0 === $page->model && null !== $row->publishedAt;
        }));
    }

    private static function holds(?string $document, string $needle): bool
    {
        return null !== $document && str_contains(GeneralCollation::fold($document), $needle);
    }
}
