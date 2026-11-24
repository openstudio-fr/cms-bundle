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

use OpenStudio\CmsBundle\Page\Storage\IndexablePageLocale;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\NextScheduledDates;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The pages in memory, for the tests of the services that read them and for the contract of the port. A page and its
 * texts are put in by column name, as a table takes them, with the defaults of the table for the columns left out.
 */
final class InMemoryPageRows implements PageRows
{
    /** @var array<int, StoredPage> */
    private array $pages = [];

    /** @var array<int, array<string, StoredPageTexts>> by page, by locale */
    private array $texts = [];

    private int $lastId = 0;

    private ?InMemoryPageContentRows $contents = null;

    /**
     * @param array<string, int|string|null> $columns
     */
    public function store(array $columns = []): int
    {
        $id = ++$this->lastId;
        $this->pages[$id] = new StoredPage(
            $id,
            (int) ($columns['parent'] ?? 0),
            (int) ($columns['position'] ?? 0),
            (int) ($columns['visible'] ?? 1),
            (string) ($columns['page_type'] ?? 'default'),
            (int) ($columns['model'] ?? 0),
            self::text($columns['content_kind'] ?? null),
            (int) ($columns['title_band'] ?? 1),
            self::text($columns['fields'] ?? null),
            self::number($columns['image_id'] ?? null),
            self::number($columns['tag_id'] ?? null),
            self::date($columns['publish_at'] ?? null),
            self::date($columns['unpublish_at'] ?? null),
            self::date($columns['deleted_at'] ?? null),
            self::number($columns['created_by'] ?? null),
            self::number($columns['updated_by'] ?? null),
            self::date($columns['created_at'] ?? null),
            self::date($columns['updated_at'] ?? null),
        );

        return $id;
    }

    /**
     * @param array<string, int|string|null> $columns
     */
    public function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->texts[$pageId][$locale] = new StoredPageTexts(
            $locale,
            self::text($columns['title'] ?? null),
            self::text($columns['slug'] ?? null),
            self::text($columns['fixed_url'] ?? null),
            self::text($columns['chapo'] ?? null),
            self::text($columns['description'] ?? null),
            self::text($columns['meta_title'] ?? null),
            self::text($columns['meta_description'] ?? null),
            self::text($columns['og_title'] ?? null),
            self::text($columns['og_description'] ?? null),
            self::number($columns['og_image_id'] ?? null),
            self::text($columns['twitter_card'] ?? null),
            self::text($columns['canonical'] ?? null),
            (int) ($columns['noindex'] ?? 0),
            (int) ($columns['nofollow'] ?? 0),
            self::text($columns['translated_fields'] ?? null),
        );
    }

    /**
     * @return array<int, StoredPage> by id
     */
    public function all(): array
    {
        return $this->pages;
    }

    public function find(int $id): ?StoredPage
    {
        return $this->pages[$id] ?? null;
    }

    public function textsIn(int $id, string $locale): StoredPageTexts
    {
        return $this->texts[$id][$locale] ?? new StoredPageTexts($locale);
    }

    /** The contents the lists read: given by InMemoryPageContentRows, which is built over these pages. */
    public function readContentsFrom(InMemoryPageContentRows $contents): void
    {
        $this->contents = $contents;
    }

    public function publishedListing(string $locale, PageListingFilter $filter = new PageListingFilter()): array
    {
        $listed = [];

        foreach ($this->pages as $id => $page) {
            $content = $this->contents?->find($id, $locale);
            $texts = $this->textsIn($id, $locale);

            if (null !== $page->deletedAt || 1 !== $page->visible || 0 !== $page->model || null === $content || !$content->isPublished()) {
                continue;
            }

            if (null !== $filter->pageType && $page->pageType !== $filter->pageType
                || null !== $filter->tagId && $page->tagId !== $filter->tagId
                || null !== $filter->ids && !\in_array($id, $filter->ids, true)
                || $id === $filter->excludingId
                || null !== $filter->titleContains && (null === $texts->title || false === mb_stripos($texts->title, $filter->titleContains))) {
                continue;
            }

            $listed[] = new ListedPage($page, $texts, $content->publishedAt);
        }

        return $listed;
    }

    public function childrenOf(array $parents): array
    {
        $ids = [];

        foreach ($this->pages as $id => $page) {
            if (\in_array($page->parent, $parents, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function indexableLocales(array $locales): array
    {
        $rows = [];

        foreach ($this->pages as $id => $page) {
            if (null !== $page->deletedAt || 1 !== $page->visible || 0 !== $page->model) {
                continue;
            }

            foreach ($locales as $locale) {
                $content = $this->contents?->find($id, $locale);

                if (null === $content || !$content->isPublished() || 0 !== $this->textsIn($id, $locale)->noindex) {
                    continue;
                }

                $rows[] = [$id, $locale, new IndexablePageLocale($id, $locale, $content->publishedAt, $page->publishAt, $page->unpublishAt)];
            }
        }

        usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column($rows, 2);
    }

    public function nextScheduledDates(\DateTimeInterface $after): NextScheduledDates
    {
        $after = StoredTime::read(StoredTime::of($after));
        $publication = null;
        $removal = null;

        foreach ($this->pages as $page) {
            if (null !== $page->deletedAt || 1 !== $page->visible || 0 !== $page->model) {
                continue;
            }

            if (null !== $page->publishAt && $page->publishAt > $after && (null === $publication || $page->publishAt < $publication)) {
                $publication = $page->publishAt;
            }

            if (null !== $page->unpublishAt && $page->unpublishAt > $after && (null === $removal || $page->unpublishAt < $removal)) {
                $removal = $page->unpublishAt;
            }
        }

        return new NextScheduledDates($publication, $removal);
    }

    private static function text(int|string|null $value): ?string
    {
        return null === $value ? null : (string) $value;
    }

    private static function number(int|string|null $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(int|string|null $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}
