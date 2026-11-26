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

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;
use OpenStudio\CmsBundle\Page\PageCard;
use OpenStudio\CmsBundle\Page\PageImage;
use OpenStudio\CmsBundle\Page\PageListQuery;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagName;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use TheliaCMS\Page\Field\PageFields;

/**
 * The single front-office read path for pages. Draft columns are never selected
 * here: a page the visitor sees is always the published snapshot.
 */
final readonly class PublishedPageRepository
{
    /** The cards of the page form, the ones X and the networks reading its tags know. */
    public const array TWITTER_CARDS = ['summary', 'summary_large_image'];

    /** Ids in one `IN` when the addresses of a list are resolved. */
    private const int ADDRESSES_PER_QUERY = 500;

    public function __construct(
        private CmsMediaLibrary $library,
        private PageFields $fields,
        private PageUrls $urls,
        private PageTagRows $tagRows,
        private PageRows $pageRows,
        private PageContentRows $contentRows,
    ) {
    }

    public function find(int $pageId, string $locale, ?\DateTimeInterface $now = null): ?PublishedPage
    {
        $page = $this->pageRows->find($pageId);

        if (null === $page || !$page->isLive($now ?? new \DateTimeImmutable())) {
            return null;
        }

        $content = $this->contentRows->find($pageId, $locale);

        if (null === $content || !$content->isPublished()) {
            return null;
        }

        $texts = $this->pageRows->textsIn($pageId, $locale);
        $tag = $this->tagOf($page);
        $tagColor = null === $tag ? null : PageTagColor::fromStored($tag->color, $tag->textColor);

        return new PublishedPage(
            id: $pageId,
            locale: $locale,
            title: (string) $texts->title,
            pageType: PageTypeCode::orDefault($page->pageType),
            html: (string) $content->publishedHtml,
            chapo: $this->nullIfBlank($texts->chapo),
            description: $this->nullIfBlank($texts->description),
            image: $this->libraryImage($page->imageId, $locale),
            metaTitle: $this->nullIfBlank($texts->metaTitle),
            metaDescription: $this->nullIfBlank($texts->metaDescription),
            noindex: 1 === $texts->noindex,
            nofollow: 1 === $texts->nofollow,
            publishedAt: $content->publishedAt,
            tag: $tag?->name,
            tagColor: $tagColor?->background,
            tagTextColor: $tagColor?->textColor(),
            fields: $this->fields->valuesFrom($page, $texts),
            provenance: $content->publishedProvenance,
            ogTitle: $this->nullIfBlank($texts->ogTitle),
            ogDescription: $this->nullIfBlank($texts->ogDescription),
            ogImage: $this->libraryImage($texts->ogImageId, $locale),
            twitterCard: self::knownCard($texts->twitterCard),
            canonical: $this->nullIfBlank($texts->canonical),
            titleBand: 0 !== $page->titleBand,
        );
    }

    /**
     * The pages online that carry this tag, the most recently published first.
     *
     * Online means what find() means: visible, out of the bin, inside the
     * publication window, and published in this language. Only the columns a
     * list needs are read; the body of a page is for find().
     *
     * @return list<PageCard>
     */
    public function withTag(string $tag, string $locale, ?\DateTimeInterface $now = null): array
    {
        $name = PageTagName::normalize($tag);

        if ('' === $name) {
            return [];
        }

        // Read once: the name the site stores is the one every card carries,
        // whatever the case the caller typed it in.
        $tag = $this->tagRows->findByName($name);

        if (null === $tag) {
            return [];
        }

        $now ??= new \DateTimeImmutable();

        $live = $this->online($this->pageRows->publishedListing($locale, new PageListingFilter(tagId: $tag->id)), $now);

        // The most recently published first; pages published at the same second by page id.
        usort($live, static fn (ListedPage $a, ListedPage $b): int => ($b->publishedAt <=> $a->publishedAt) ?: $a->page->id <=> $b->page->id);

        $urls = $this->urlsOf(array_map(static fn (ListedPage $listed): int => $listed->page->id, $live), $locale);
        $color = PageTagColor::fromStored($tag->color, $tag->textColor);

        $cards = [];
        /** @var array<string, FieldDefinitions> $definitions read once per type */
        $definitions = [];

        foreach ($live as $listed) {
            $page = $listed->page;
            $type = PageTypeCode::orDefault($page->pageType);
            $definitions[$type] ??= $this->fields->definitionsOfStored($page);

            $cards[] = new PageCard(
                id: $page->id,
                locale: $locale,
                title: (string) $listed->texts->title,
                url: $urls[$page->id] ?? '',
                pageType: $type,
                chapo: $this->nullIfBlank($listed->texts->chapo),
                description: $this->nullIfBlank($listed->texts->description),
                image: $this->libraryImage($page->imageId, $locale),
                tag: $tag->name,
                tagColor: $color?->background,
                tagTextColor: $color?->textColor(),
                publishedAt: $listed->publishedAt,
                fields: $this->fields->valuesFrom($page, $listed->texts, $definitions[$type]),
            );
        }

        return $cards;
    }

    /**
     * The pages online of a type, the model left out: what a list of the
     * recipes of the site shows. Online means what find() means.
     *
     * The pages of the type are read once and ordered, filtered and cut
     * here: the values live in JSON, and a series of pages is a few hundred
     * at most (docs/adr/0009).
     *
     * @return list<PageCard>
     */
    public function ofType(string $pageType, string $locale, ?PageListQuery $query = null, ?\DateTimeInterface $now = null): array
    {
        if (!PageTypeCode::isValid($pageType)) {
            return [];
        }

        return $this->listed($pageType, null, $locale, $query ?? new PageListQuery(), $now ?? new \DateTimeImmutable());
    }

    /**
     * The pages online under a page (0 for the root of the site): right under
     * it, or at any depth when `$wholeBranch`, of one type or of any
     * (`$pageType` null). What the list
     * of a section of a site shows: the news under "News", the articles of a
     * rubric. A page under one that is offline is listed all the same: the
     * list names what can be read, not the way to it.
     *
     * A sort on a field reads the fields of `$pageType`; with pages of any
     * type, it falls back to the most recent first.
     *
     * @return list<PageCard>
     */
    public function under(int $parentId, bool $wholeBranch, ?string $pageType, string $locale, ?PageListQuery $query = null, ?\DateTimeInterface $now = null): array
    {
        if ($parentId < 0 || (null !== $pageType && !PageTypeCode::isValid($pageType))) {
            return [];
        }

        // Under the root at any depth is the whole site: no list of ids to build.
        $ids = 0 === $parentId && $wholeBranch ? null : ($wholeBranch ? $this->descendantIds($parentId) : $this->childIds($parentId));

        if ([] === $ids) {
            return [];
        }

        return $this->listed($pageType, $ids, $locale, $query ?? new PageListQuery(), $now ?? new \DateTimeImmutable());
    }

    /**
     * @param list<int>|null $ids the pages to pick from, or null for every page
     *
     * @return list<PageCard>
     */
    private function listed(?string $pageType, ?array $ids, string $locale, PageListQuery $query, \DateTimeInterface $now): array
    {
        $online = $this->online($this->pageRows->publishedListing($locale, new PageListingFilter(pageType: $pageType, ids: $ids)), $now);

        /** @var array<string, FieldDefinitions> $definitionsByType */
        $definitionsByType = [];
        $rows = [];

        foreach ($online as $listed) {
            $type = PageTypeCode::orDefault($listed->page->pageType);
            $definitions = $definitionsByType[$type] ??= $this->fields->definitionsOfStored($listed->page);
            $values = $this->fields->valuesFrom($listed->page, $listed->texts, $definitions);

            if (!$query->matches($values, $definitions)) {
                continue;
            }

            $rows[] = [
                'listed' => $listed,
                'type' => $type,
                'title' => (string) $listed->texts->title,
                'position' => $listed->page->position,
                'published_at' => $listed->publishedAt,
                'values' => $values,
            ];
        }

        if ([] === $rows) {
            return [];
        }

        $sortedBy = null === $pageType ? FieldDefinitions::none() : $definitionsByType[$pageType];
        usort($rows, static fn (array $a, array $b): int => $query->compare($a, $b, $sortedBy));
        $rows = \array_slice($rows, $query->offset, $query->limit);
        $urls = $this->urlsOf(array_map(static fn (array $row): int => $row['listed']->page->id, $rows), $locale);
        /** @var array<int, StoredTag|null> $tags read once per tag */
        $tags = [];

        return array_map(function (array $row) use ($locale, $urls, &$tags): PageCard {
            $listed = $row['listed'];
            $page = $listed->page;
            $tag = null === $page->tagId ? null : ($tags[$page->tagId] ??= $this->tagRows->find($page->tagId));
            $color = null === $tag ? null : PageTagColor::fromStored($tag->color, $tag->textColor);

            return new PageCard(
                id: $page->id,
                locale: $locale,
                title: $row['title'],
                url: $urls[$page->id] ?? '',
                pageType: $row['type'],
                chapo: $this->nullIfBlank($listed->texts->chapo),
                description: $this->nullIfBlank($listed->texts->description),
                image: $this->libraryImage($page->imageId, $locale),
                tag: $tag?->name,
                tagColor: $color?->background,
                tagTextColor: $color?->textColor(),
                publishedAt: $row['published_at'],
                fields: $row['values'],
            );
        }, $rows);
    }

    /**
     * What the lists show out of the pages the storage listed: the ones online at this instant (`StoredPage::isLive()`).
     *
     * @param list<ListedPage> $listed
     *
     * @return list<ListedPage>
     */
    private function online(array $listed, ?\DateTimeInterface $now): array
    {
        $now ??= new \DateTimeImmutable();

        return array_values(array_filter($listed, static fn (ListedPage $row): bool => $row->page->isLive($now)));
    }

    /**
     * @return list<int>
     */
    private function childIds(int $parentId): array
    {
        return $this->pageRows->childrenOf([$parentId]);
    }

    /**
     * The pages under this one at any depth, the bin included: the list
     * leaves those out on its own.
     *
     * @return list<int>
     */
    private function descendantIds(int $parentId): array
    {
        $ids = [];
        $frontier = [$parentId];

        while ([] !== $frontier) {
            // A page written by hand under one of its own children would loop.
            $frontier = array_values(array_diff($this->pageRows->childrenOf($frontier), $ids, [$parentId]));
            array_push($ids, ...$frontier);
        }

        return $ids;
    }

    /**
     * The draft of a page, shaped exactly like a published one so the same
     * template renders it.
     *
     * Only reachable through a signed preview link, and always marked
     * `noindex`: a draft that a search engine picks up is a page published by
     * accident.
     */
    public function draft(int $pageId, string $locale): ?PublishedPage
    {
        $page = $this->pageRows->find($pageId);

        if (null === $page || null !== $page->deletedAt) {
            return null;
        }

        $content = $this->contentRows->find($pageId, $locale);

        if (null === $content || null === $content->draftHtml) {
            return null;
        }

        $texts = $this->pageRows->textsIn($pageId, $locale);
        $tag = $this->tagOf($page);
        $tagColor = null === $tag ? null : PageTagColor::fromStored($tag->color, $tag->textColor);

        return new PublishedPage(
            id: $pageId,
            locale: $locale,
            title: (string) $texts->title,
            pageType: PageTypeCode::orDefault($page->pageType),
            html: $content->draftHtml,
            chapo: $this->nullIfBlank($texts->chapo),
            description: $this->nullIfBlank($texts->description),
            image: $this->libraryImage($page->imageId, $locale),
            metaTitle: $this->nullIfBlank($texts->metaTitle),
            metaDescription: $this->nullIfBlank($texts->metaDescription),
            noindex: true,
            nofollow: true,
            tag: $tag?->name,
            tagColor: $tagColor?->background,
            tagTextColor: $tagColor?->textColor(),
            fields: $this->fields->valuesFrom($page, $texts),
            provenance: $content->draftProvenance,
            ogTitle: $this->nullIfBlank($texts->ogTitle),
            ogDescription: $this->nullIfBlank($texts->ogDescription),
            ogImage: $this->libraryImage($texts->ogImageId, $locale),
            twitterCard: self::knownCard($texts->twitterCard),
            canonical: $this->nullIfBlank($texts->canonical),
            titleBand: 0 !== $page->titleBand,
        );
    }

    /**
     * Whether a visitor opening this page in this language gets it, rather than
     * a 404.
     *
     * Same conditions as find(), without reading the published HTML: callers
     * ask this about pages they are not going to render, and that column holds
     * the whole page.
     */
    public function isReachable(int $pageId, string $locale, ?\DateTimeInterface $now = null): bool
    {
        $page = $this->pageRows->find($pageId);

        if (null === $page || !$page->isLive($now ?? new \DateTimeImmutable())) {
            return false;
        }

        return $this->contentRows->isPublished($pageId, $locale);
    }

    /**
     * Locales the page is actually published in — feeds hreflang and the
     * language switcher.
     *
     * @return list<string>
     */
    public function publishedLocales(int $pageId): array
    {
        return $this->contentRows->publishedLocales($pageId);
    }

    private function tagOf(StoredPage $page): ?StoredTag
    {
        return null === $page->tagId ? null : $this->tagRows->find($page->tagId);
    }

    /**
     * The addresses of the pages, read in one query per batch rather than one
     * per card.
     *
     * @param list<int> $ids
     *
     * @return array<int, string> by page id
     */
    private function urlsOf(array $ids, string $locale): array
    {
        $urls = [];

        foreach (array_chunk($ids, self::ADDRESSES_PER_QUERY) as $batch) {
            $urls += $this->urls->urls($batch, $locale);
        }

        return $urls;
    }

    private function nullIfBlank(?string $value): ?string
    {
        return '' === trim((string) $value) ? null : $value;
    }

    /**
     * The card a share shows, when the page names one the networks know: a
     * value an import or an older version left in the row is no choice.
     */
    private static function knownCard(?string $card): ?string
    {
        return \in_array($card, self::TWITTER_CARDS, true) ? $card : null;
    }

    /**
     * Null for a page without an image, and for one whose image has since been
     * deleted from the library: there is no foreign key to keep the id honest.
     */
    private function libraryImage(?int $imageId, string $locale): ?PageImage
    {
        if (null === $imageId) {
            return null;
        }

        $image = $this->library->find($imageId);

        // A video is no image of a page: its address is not one an `<img>` takes.
        if (null === $image || $image->isVideo()) {
            return null;
        }

        $url = $this->library->publicUrl($image);

        if (null === $url) {
            return null;
        }

        return new PageImage(
            id: $image->id,
            url: $url,
            alt: $image->decorative ? '' : $this->nullIfBlank($image->textsIn($locale)->alt),
            width: $image->width,
            height: $image->height,
        );
    }
}
