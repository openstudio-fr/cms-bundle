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

use OpenStudio\CmsBundle\Page\Storage\IndexablePageLocale;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\NextScheduledDates;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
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

    public function findMany(array $ids, ?string $orderedByTitleIn = null): array
    {
        $pages = [];

        foreach (array_unique($ids) as $id) {
            if (isset($this->pages[$id])) {
                $pages[$id] = $this->pages[$id];
            }
        }

        ksort($pages);

        if (null === $orderedByTitleIn) {
            return $pages;
        }

        // The order of the column: utf8mb4_general_ci, a title with no case, no accent and no trailing space, nulls first.
        $key = fn (int $id): ?string => self::collated($this->texts[$id][$orderedByTitleIn]->title ?? null);

        uksort($pages, static fn (int $one, int $other): int => [$key($one) ?? '', null !== $key($one), $one] <=> [$key($other) ?? '', null !== $key($other), $other]);

        return $pages;
    }

    /**
     * A text as `utf8mb4_general_ci` compares it for `LIKE`: no case and no accent, the spaces at the end kept.
     */
    public static function folded(string $text): string
    {
        return mb_strtoupper((string) preg_replace('/\p{Mn}/u', '', (string) \Normalizer::normalize($text, \Normalizer::FORM_D)));
    }

    /**
     * A title as `utf8mb4_general_ci` orders it: folded, with no space at the end; null for no title.
     */
    public static function collated(?string $title): ?string
    {
        return null === $title ? null : rtrim(self::folded($title), ' ');
    }

    /**
     * @return array<string, StoredPageTexts> the texts of a page by language
     */
    public function textsOf(int $id): array
    {
        return $this->texts[$id] ?? [];
    }

    public function titlesIn(array $ids, string $locale): array
    {
        $titles = [];

        foreach ($this->findMany($ids) as $id => $page) {
            $titles[$id] = $this->texts[$id][$locale]->title ?? null;
        }

        return $titles;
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

    public function childrenOf(array $parents, bool $inBin = true): array
    {
        $ids = [];

        foreach ($this->pages as $id => $page) {
            if (\in_array($page->parent, $parents, true) && ($inBin || null === $page->deletedAt)) {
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

    public function count(): int
    {
        return \count($this->pages);
    }

    public function ordinaryChildrenOf(int $parent): array
    {
        $children = array_values(array_filter($this->pages, static fn (StoredPage $page): bool => $page->parent === $parent && null === $page->deletedAt && 0 === $page->model));
        usort($children, static fn (StoredPage $a, StoredPage $b): int => [$a->position, $a->id] <=> [$b->position, $b->id]);

        return $children;
    }

    public function textsOfPages(array $ids): array
    {
        $texts = [];

        foreach (array_unique($ids) as $id) {
            if (isset($this->pages[$id], $this->texts[$id])) {
                $byLocale = $this->texts[$id];
                uksort($byLocale, GeneralCollation::compare(...));
                $texts[$id] = $byLocale;
            }
        }

        ksort($texts);

        return $texts;
    }

    public function inTreeOrder(): array
    {
        $pages = array_values(array_filter($this->pages, static fn (StoredPage $page): bool => null === $page->deletedAt));
        usort($pages, static fn (StoredPage $a, StoredPage $b): int => [$a->parent, $a->position, $a->id] <=> [$b->parent, $b->position, $b->id]);

        return $pages;
    }

    public function showing(array $imageIds): array
    {
        $showing = [];

        foreach ($this->pages as $page) {
            if (null === $page->deletedAt && null !== $page->imageId && \in_array($page->imageId, $imageIds, true)) {
                $showing[$page->id] = $page->imageId;
            }
        }

        ksort($showing);

        return $showing;
    }

    public function binnedBefore(\DateTimeInterface $cutoff): array
    {
        $cutoff = StoredTime::read(StoredTime::of($cutoff));
        $binned = array_values(array_filter($this->pages, static fn (StoredPage $page): bool => null !== $page->deletedAt && $page->deletedAt < $cutoff));
        usort($binned, static fn (StoredPage $a, StoredPage $b): int => [$a->deletedAt, $a->id] <=> [$b->deletedAt, $b->id]);

        return $binned;
    }

    public function ofKind(string $kind, bool $inBin = false): array
    {
        $found = array_values(array_filter($this->pages, static fn (StoredPage $page): bool => 2 === $page->model && $page->contentKind === $kind && $inBin === (null !== $page->deletedAt)));

        if ($inBin) {
            usort($found, static fn (StoredPage $a, StoredPage $b): int => [$b->deletedAt, $b->id] <=> [$a->deletedAt, $a->id]);
        } else {
            usort($found, static fn (StoredPage $a, StoredPage $b): int => $a->id <=> $b->id);
        }

        return $found;
    }

    public function overwrite(int $id, NewPage $values, ?int $changedBy): void
    {
        $this->change($id, [
            'parent' => $values->parent,
            'position' => $values->position,
            'visible' => $values->visible,
            'page_type' => $values->pageType,
            'model' => $values->model,
            'content_kind' => $values->contentKind,
            'title_band' => $values->titleBand,
            'fields' => $values->fields,
            'image_id' => $values->imageId,
            'tag_id' => $values->tagId,
            'publish_at' => self::moment($values->publishAt),
            'unpublish_at' => self::moment($values->unpublishAt),
            'updated_by' => $changedBy,
            'updated_at' => StoredTime::now(),
        ]);
    }

    public function modelsOf(string $pageType): array
    {
        return array_keys(array_filter($this->pages, static fn (StoredPage $page): bool => $page->pageType === $pageType && 1 === $page->model));
    }

    public function idsOutOfTheBin(array $only = [], ?int $model = null, ?int $exceptModel = null): array
    {
        $ids = array_keys(array_filter($this->pages, static fn (StoredPage $page): bool => null === $page->deletedAt
            && ([] === $only || \in_array($page->id, $only, true))
            && (null === $model || $page->model === $model)
            && (null === $exceptModel || $page->model !== $exceptModel)));
        sort($ids);

        return $ids;
    }

    public function create(NewPage $page): int
    {
        $now = StoredTime::now();

        return $this->store([
            'parent' => $page->parent,
            'position' => $page->position,
            'visible' => $page->visible,
            'page_type' => $page->pageType,
            'model' => $page->model,
            'content_kind' => $page->contentKind,
            'title_band' => $page->titleBand,
            'fields' => $page->fields,
            'image_id' => $page->imageId,
            'tag_id' => $page->tagId,
            'publish_at' => self::moment($page->publishAt),
            'unpublish_at' => self::moment($page->unpublishAt),
            'created_by' => $page->createdBy,
            'updated_by' => $page->createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function saveSettings(int $id, PageSettings $settings): void
    {
        $this->change($id, [
            'parent' => $settings->parent,
            'page_type' => $settings->pageType,
            'visible' => $settings->visible,
            'title_band' => $settings->titleBand,
            'fields' => $settings->fields,
            'image_id' => $settings->imageId,
            'tag_id' => $settings->tagId,
            'publish_at' => self::moment($settings->publishAt),
            'unpublish_at' => self::moment($settings->unpublishAt),
            'updated_by' => $settings->changedBy,
            'updated_at' => StoredTime::now(),
        ]);
    }

    public function writeFields(int $id, ?string $fields, ?int $changedBy): void
    {
        $this->change($id, ['fields' => $fields, 'updated_by' => $changedBy, 'updated_at' => StoredTime::now()]);
    }

    public function writeTexts(int $id, StoredPageTexts $texts, ?int $changedBy): void
    {
        if (!isset($this->pages[$id])) {
            return;
        }

        $this->texts[$id][$texts->locale] = $texts;
        $this->change($id, ['updated_by' => $changedBy, 'updated_at' => StoredTime::now()]);
    }

    public function writeSlug(int $id, string $locale, string $slug): void
    {
        if (!isset($this->pages[$id])) {
            return;
        }

        $held = $this->textsIn($id, $locale);
        $this->texts[$id][$locale] = new StoredPageTexts(
            $locale,
            $held->title,
            $slug,
            $held->fixedUrl,
            $held->chapo,
            $held->description,
            $held->metaTitle,
            $held->metaDescription,
            $held->ogTitle,
            $held->ogDescription,
            $held->ogImageId,
            $held->twitterCard,
            $held->canonical,
            $held->noindex,
            $held->nofollow,
            $held->translatedFields,
        );
    }

    public function arrange(array $places, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($places as $place) {
            $this->change($place->pageId, ['parent' => $place->parent, 'position' => $place->position, 'updated_by' => $changedBy, 'updated_at' => $now]);
        }
    }

    public function setVisibility(array $ids, bool $visible, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($ids as $id) {
            $this->change($id, ['visible' => $visible ? 1 : 0, 'updated_by' => $changedBy, 'updated_at' => $now]);
        }
    }

    public function setTag(array $ids, ?int $tagId, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($ids as $id) {
            $this->change($id, ['tag_id' => $tagId, 'updated_by' => $changedBy, 'updated_at' => $now]);
        }
    }

    public function moveToBin(array $ids, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($ids as $id) {
            $this->change($id, ['deleted_at' => $now, 'updated_by' => $changedBy, 'updated_at' => $now]);
        }
    }

    public function restore(array $ids, ?int $changedBy): void
    {
        $now = StoredTime::now();

        foreach ($ids as $id) {
            $this->change($id, ['deleted_at' => null, 'updated_by' => $changedBy, 'updated_at' => $now]);
        }
    }

    public function purge(array $ids): void
    {
        foreach ($ids as $id) {
            unset($this->pages[$id], $this->texts[$id]);
        }
    }

    public function signAs(array $ids, ?int $changedBy): void
    {
        foreach ($ids as $id) {
            $this->change($id, ['updated_by' => $changedBy]);
        }
    }

    /**
     * Puts the columns given on a page that exists, the others as they were.
     *
     * @param array<string, int|string|null> $columns
     */
    private function change(int $id, array $columns): void
    {
        $page = $this->pages[$id] ?? null;

        if (null === $page) {
            return;
        }

        $held = [
            'parent' => $page->parent,
            'position' => $page->position,
            'visible' => $page->visible,
            'page_type' => $page->pageType,
            'model' => $page->model,
            'content_kind' => $page->contentKind,
            'title_band' => $page->titleBand,
            'fields' => $page->fields,
            'image_id' => $page->imageId,
            'tag_id' => $page->tagId,
            'publish_at' => self::moment($page->publishAt),
            'unpublish_at' => self::moment($page->unpublishAt),
            'deleted_at' => self::moment($page->deletedAt),
            'created_by' => $page->createdBy,
            'updated_by' => $page->updatedBy,
            'created_at' => self::moment($page->createdAt),
            'updated_at' => self::moment($page->updatedAt),
        ];
        // `store()` numbers the page it is given: it is made to number this one again.
        $lastId = $this->lastId;
        $this->lastId = $id - 1;
        $this->store($columns + $held);
        $this->lastId = $lastId;
    }

    private static function moment(?\DateTimeInterface $date): ?string
    {
        return null === $date ? null : StoredTime::of($date);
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
