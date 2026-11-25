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

namespace TheliaCMS\Tests\Support;

use OpenStudio\CmsBundle\Page\Admin\PageDate;
use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\AdminListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The back-office list of the pages in memory, over the pages and the contents of the other doubles. The states are
 * decided by PageStatus::resolve() (the rule the SQL of the adapters has to agree with), the orders by the collation
 * of the columns (`utf8mb4_general_ci`: no case, no accent, no space at the end), the search as `LIKE` reads it with
 * no wildcard in the text.
 */
final class InMemoryPageListRows implements PageListRows
{
    public function __construct(
        private readonly InMemoryPageRows $pages,
        private readonly InMemoryPageContentRows $contents,
    ) {
    }

    public function tree(string $locale, array $parents): array
    {
        $pages = array_filter($this->pages->all(), static fn (StoredPage $page): bool => null === $page->deletedAt && 0 === $page->model && \in_array($page->parent, $parents, true));
        usort($pages, static fn (StoredPage $one, StoredPage $other): int => [$one->parent, $one->position, $one->id] <=> [$other->parent, $other->position, $other->id]);

        $byParent = [];

        foreach ($pages as $page) {
            $byParent[$page->parent][] = $this->listed($page, $locale);
        }

        return $byParent;
    }

    public function matching(string $locale, PageListCriteria $criteria, int $offset, int $limit): array
    {
        $pages = $this->kept($locale, $criteria);
        usort($pages, fn (StoredPage $one, StoredPage $other): int => $this->order($locale, $criteria, $one, $other));

        return array_map(fn (StoredPage $page): AdminListedPage => $this->listed($page, $locale), \array_slice($pages, max(0, $offset), max(0, $limit)));
    }

    public function countMatching(string $locale, PageListCriteria $criteria): int
    {
        return \count($this->kept($locale, $criteria));
    }

    public function contentsOf(array $ids, string $locale): array
    {
        $contents = [];

        foreach (array_unique($ids) as $id) {
            $content = $this->contents->find($id, $locale);

            if (null !== $content) {
                $contents[$id] = $content;
            }
        }

        ksort($contents);

        return $contents;
    }

    public function titlesInOtherLanguages(array $ids, string $locale): array
    {
        $titles = [];

        foreach (array_unique($ids) as $id) {
            $texts = $this->pages->textsOf($id);
            ksort($texts);

            foreach ($texts as $code => $other) {
                if ($code !== $locale && '' !== trim((string) $other->title)) {
                    $titles[$id] = trim((string) $other->title);

                    break;
                }
            }
        }

        ksort($titles);

        return $titles;
    }

    public function ancestorTitles(array $ids, string $locale): array
    {
        $pending = array_fill_keys($ids, true);
        unset($pending[0]);
        $known = [];

        while ([] !== $pending) {
            $ids = array_keys($pending);
            sort($ids);
            $pending = [];

            foreach ($ids as $id) {
                $page = $this->pages->find($id);

                if (null === $page || isset($known[$id])) {
                    continue;
                }

                $known[$id] = ['parent' => $page->parent, 'title' => $this->pages->textsIn($id, $locale)->title];

                if ($page->parent > 0 && !isset($known[$page->parent])) {
                    $pending[$page->parent] = true;
                }
            }
        }

        return $known;
    }

    private function listed(StoredPage $page, string $locale): AdminListedPage
    {
        return new AdminListedPage($page, new StoredPageTexts($locale, $this->pages->textsIn($page->id, $locale)->title));
    }

    /**
     * @return list<StoredPage>
     */
    private function kept(string $locale, PageListCriteria $criteria): array
    {
        $kept = [];

        foreach ($this->pages->all() as $page) {
            $title = $this->pages->textsIn($page->id, $locale)->title;
            $content = $this->contents->find($page->id, $locale);

            if (null !== $page->deletedAt || 0 !== $page->model
                || '' !== $criteria->search && (null === $title || !str_contains(InMemoryPageRows::folded($title), InMemoryPageRows::folded($criteria->search)))
                || null !== $criteria->visible && $page->visible !== ($criteria->visible ? 1 : 0)
                || $criteria->untagged && null !== $page->tagId
                || !$criteria->untagged && null !== $criteria->tagId && $page->tagId !== $criteria->tagId
                || null !== $criteria->pageType && $page->pageType !== $criteria->pageType
                || null !== $criteria->author && $page->updatedBy !== $criteria->author
                || null !== $criteria->inside && $page->parent !== $criteria->inside
                || [] !== $criteria->statuses && !\in_array(PageStatus::resolve($page, $content, $criteria->now), $criteria->statuses, true)) {
                continue;
            }

            if (null !== $criteria->date) {
                $date = $this->dateOf($criteria->date, $page, $content)?->format(StoredTime::FORMAT);

                if (null !== $criteria->from && (null === $date || $date < $criteria->from->format('Y-m-d 00:00:00'))
                    || null !== $criteria->to && (null === $date || $date >= $criteria->to->modify('+1 day')->format('Y-m-d 00:00:00'))) {
                    continue;
                }
            }

            $kept[] = $page;
        }

        return $kept;
    }

    private function dateOf(PageDate $date, StoredPage $page, ?StoredPageContent $content): ?\DateTimeImmutable
    {
        return match ($date) {
            PageDate::Modified => [] === ($dates = array_filter([$page->updatedAt, $content?->updatedAt])) ? null : max($dates),
            PageDate::Created => $page->createdAt,
            PageDate::Published => $content?->publishedAt,
            PageDate::PublishOn => $page->publishAt,
            PageDate::UnpublishOn => $page->unpublishAt,
        };
    }

    private function order(string $locale, PageListCriteria $criteria, StoredPage $one, StoredPage $other): int
    {
        if (null !== $criteria->inside && null === $criteria->sort) {
            return [$one->position, $one->id] <=> [$other->position, $other->id];
        }

        $sort = $criteria->sort ?? PageSort::Title;
        $value = fn (StoredPage $page): ?string => match ($sort) {
            PageSort::Title => $this->title($page, $locale),
            PageSort::Modified => $this->dateOf(PageDate::Modified, $page, $this->contents->find($page->id, $locale))?->format(StoredTime::FORMAT),
            PageSort::Created => $page->createdAt?->format(StoredTime::FORMAT),
        };
        // A title that is empty is missing, as a date that is null: last in both directions.
        $missing = static fn (?string $key): int => null === $key || '' === $key ? 1 : 0;
        $first = $value($one);
        $second = $value($other);

        if ($missing($first) !== $missing($second)) {
            return $missing($first) <=> $missing($second);
        }

        $direction = $criteria->descending ? -1 : 1;

        // Compared as text, as the column is: "10" comes before "9".
        return $direction * (strcmp($first ?? '', $second ?? '') ?: $one->id <=> $other->id);
    }

    private function title(StoredPage $page, string $locale): ?string
    {
        return InMemoryPageRows::collated($this->pages->textsIn($page->id, $locale)->title);
    }
}
