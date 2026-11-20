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

namespace TheliaCMS\Media;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\ImageState;
use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\MediaDescriptions;
use OpenStudio\CmsBundle\Media\MediaFile;
use OpenStudio\CmsBundle\Media\MediaFilter;
use OpenStudio\CmsBundle\Media\MediaKind;
use OpenStudio\CmsBundle\Media\MediaOrder;
use OpenStudio\CmsBundle\Media\MediaResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use TheliaCMS\Media\Icon\IconNames;

/**
 * The slice of the media library that belongs to the CMS.
 *
 * Images uploaded from the page builder are stored in the media library like
 * any other, and marked with a tag: the library is shared with the rest of the
 * shop, but the editor only offers what was uploaded for content pages.
 */
final readonly class CmsMediaLibrary implements MediaResolver, MediaDescriptions
{
    /** Title of the tag every image uploaded from the builder carries. */
    public const string TAG = 'cms';

    private const string TAG_COLOUR = '#1d4ed8';

    public function __construct(
        private Languages $languages,
        private RequestStack $requests,
        private MediaLibrary $media,
        private MediaTags $tags,
        private IconNames $iconNames,
    ) {
    }

    /**
     * Locale the image title is written in.
     *
     * Always resolved here and passed explicitly: the library falls back to
     * the admin session, which does not exist on the command line.
     */
    public function locale(): string
    {
        $request = $this->requests->getCurrentRequest();

        return null !== $request
            ? $this->languages->edited($request)->locale
            : $this->languages->default()->locale;
    }

    public function find(int $imageId): ?MediaRecord
    {
        return $this->media->find($imageId);
    }

    public function tag(int $imageId): void
    {
        $this->tags->link($imageId, $this->tagId());
    }

    /**
     * Public URL of an image at its stored size.
     *
     * Resized variants are not built here: the image route reads its size as
     * `width,height` and squares the image unless the ratio-preserving `!` form
     * is used, so the widths of a srcset are composed by the ImageRewriter.
     */
    public function publicUrl(MediaRecord $image): ?string
    {
        return MediaAddresses::of($image);
    }

    /**
     * The library image an editor URL points at, with the dimensions of the
     * stored file. Returns null for anything the library does not own.
     */
    public function fromUrl(string $url): ?MediaFile
    {
        if (1 !== preg_match('#^/image-library/(\d+)/#', $url, $matches)) {
            return null;
        }

        $image = $this->media->find((int) $matches[1]);

        // The image route answers 404 for a video: an address that names one is no image.
        if (null === $image || $image->isVideo() || null === $image->fileName) {
            return null;
        }

        return new MediaFile(
            id: $image->id,
            format: pathinfo($image->fileName, \PATHINFO_EXTENSION),
            width: $image->width,
            height: $image->height,
        );
    }

    /**
     * The state of every library image the addresses point at, in one read: a
     * page of thirty images costs the same as a page of one. A video has no
     * state: it is never read as an image to describe.
     */
    public function statesOf(array $urls, string $locale): array
    {
        $idsByUrl = $this->idsByUrl($urls);
        $stateById = [];

        foreach ($this->media->findMany(array_values(array_unique($idsByUrl))) as $id => $image) {
            if (null === $image->fileName || $image->isVideo()) {
                continue;
            }

            $stateById[$id] = match (true) {
                $image->decorative => ImageState::Decorative,
                '' !== $this->alternativeText($image, $locale) => ImageState::Described,
                default => ImageState::Undescribed,
            };
        }

        $states = [];

        foreach ($idsByUrl as $url => $id) {
            if (isset($stateById[$id])) {
                $states[$url] = $stateById[$id];
            }
        }

        return $states;
    }

    /**
     * The text of every library image the addresses point at, in one read, as
     * `statesOf()` reads their state: a decorative image is drawn with an empty
     * text whatever it holds, a described one with its text in the language.
     */
    public function alternativeTextsOf(array $urls, string $locale): array
    {
        $idsByUrl = $this->idsByUrl($urls);
        $textById = [];

        foreach ($this->media->findMany(array_values(array_unique($idsByUrl))) as $id => $image) {
            if (null === $image->fileName || $image->isVideo()) {
                continue;
            }

            // Trimmed as `statesOf()` trims it: what it calls described is what is written.
            $text = $this->alternativeText($image, $locale);

            if ($image->decorative) {
                $textById[$id] = '';
            } elseif ('' !== $text) {
                $textById[$id] = $text;
            }
        }

        $texts = [];

        foreach ($idsByUrl as $url => $id) {
            if (isset($textById[$id])) {
                $texts[$url] = $textById[$id];
            }
        }

        return $texts;
    }

    /**
     * Images of the library the CMS owns, most recent first.
     *
     * The library ships no listing service, so the query lives here. A search
     * term matches a title, an alternative text, a caption or one of the image
     * tags. Every kind of file is listed unless `$kind` narrows it.
     *
     * @return list<MediaRecord>
     */
    public function images(?string $search = null, int $limit = 200, ?MediaKind $kind = null): array
    {
        $imageIds = $this->ofKind($this->taggedImageIds($this->tagId()), $kind);

        if ([] === $imageIds) {
            return [];
        }

        if (null !== $search && '' !== $search) {
            $imageIds = $this->matching($imageIds, $search);

            if ([] === $imageIds) {
                return [];
            }
        }

        $locale = $this->languages->default()->locale;

        return array_values($this->media->findMany($this->media->ordered($imageIds, MediaOrder::Newest, $locale, $locale, 0, $limit)));
    }

    /**
     * How many images the library holds, and how many carry no description.
     *
     * Counted in the library rather than over the rows the grid loaded: the
     * grid is capped, so counting it announces the size of a page as the size
     * of the library.
     *
     * @return array{total: int, undescribed: int}
     */
    public function counts(string $locale, ?string $search = null, ?MediaKind $kind = null): array
    {
        $imageIds = $this->ofKind($this->taggedImageIds($this->tagId()), $kind);

        if (null !== $search && '' !== $search) {
            $imageIds = $this->matching($imageIds, $search);
        }

        if ([] === $imageIds) {
            return ['total' => 0, 'undescribed' => 0];
        }

        return ['total' => \count($imageIds), 'undescribed' => \count($this->undescribed($imageIds, $locale))];
    }

    /**
     * The images of the CMS a search, a tag and a filter leave, in no order.
     *
     * "Unused" is let through: what uses an image is read from the content of
     * the pages, which the media screens do, not the library.
     *
     * @param list<int>  $only named images, the others left out
     * @param ?MediaKind $kind only the images or only the videos; both when null
     *
     * @return list<int>
     */
    public function selection(string $locale, ?string $search = null, ?MediaFilter $filter = null, ?string $tag = null, array $only = [], ?MediaKind $kind = null): array
    {
        $imageIds = $this->ofKind($this->taggedImageIds($this->tagId()), $kind);

        if ([] !== $only) {
            $imageIds = array_values(array_intersect($imageIds, $only));
        }

        if ([] !== $imageIds && null !== $search && '' !== $search) {
            $imageIds = $this->matching($imageIds, $search);
        }

        if ([] !== $imageIds && null !== $tag && '' !== $tag) {
            $tagId = $this->existingTagId($tag);
            $imageIds = null === $tagId ? [] : array_values(array_intersect($imageIds, $this->taggedImageIds($tagId)));
        }

        if ([] === $imageIds) {
            return [];
        }

        return match ($filter) {
            MediaFilter::ToDescribe => $this->undescribed($imageIds, $locale),
            MediaFilter::Decorative => $this->media->matching($imageIds, new MediaCriteria(decorative: true)),
            MediaFilter::Icons => array_values(array_intersect($imageIds, array_keys($this->iconNames->namesByImage()))),
            MediaFilter::Unused, null => $imageIds,
        };
    }

    /**
     * One page of these images in the order asked. A title is read in the
     * language edited, then in the default one, then the file name stands
     * for it, as the screens show it.
     *
     * @param list<int> $imageIds
     *
     * @return list<MediaRecord>
     */
    public function sorted(array $imageIds, MediaOrder $order, string $locale, int $offset, int $limit): array
    {
        if ([] === $imageIds || $limit <= 0) {
            return [];
        }

        $pageIds = $this->media->ordered($imageIds, $order, $locale, $this->languages->default()->locale, $offset, $limit);

        return array_values($this->media->findMany($pageIds));
    }

    /**
     * The tags the images of the CMS carry, the CMS one aside, by title, with
     * how many images carry each.
     *
     * @return array<string, int>
     */
    public function tagCounts(?MediaKind $kind = null): array
    {
        $imageIds = $this->ofKind($this->taggedImageIds($this->tagId()), $kind);

        if ([] === $imageIds) {
            return [];
        }

        $perTag = [];
        $cmsTag = $this->tagId();

        foreach ($this->tags->tagsOf($imageIds) as $tagIds) {
            foreach ($tagIds as $tagId) {
                if ($tagId !== $cmsTag) {
                    $perTag[$tagId] = ($perTag[$tagId] ?? 0) + 1;
                }
            }
        }

        $counts = [];

        foreach ($this->tags->findMany(array_keys($perTag)) as $tagId => $tag) {
            $title = $this->titleOf($tag->titles);

            if (null !== $title && '' !== $title) {
                $counts[$title] = ($counts[$title] ?? 0) + $perTag[$tagId];
            }
        }

        ksort($counts, \SORT_NATURAL | \SORT_FLAG_CASE);

        return $counts;
    }

    /**
     * The images among these that say nothing in the language: neither a
     * non-blank alternative text there nor decorative. An image with no row
     * at all in the language says nothing in it either. A video is never
     * among them: it has no alternative text to give, and an icon is left out.
     *
     * @param list<int> $imageIds
     *
     * @return list<int>
     */
    private function undescribed(array $imageIds, string $locale): array
    {
        if ([] === $imageIds) {
            return [];
        }

        return $this->media->matching(
            array_values(array_diff($imageIds, array_keys($this->iconNames->namesByImage()))),
            new MediaCriteria(undescribedIn: $locale),
        );
    }

    /**
     * These identifiers narrowed to one kind of file; all of them when none is asked.
     *
     * @param list<int> $imageIds
     *
     * @return list<int>
     */
    private function ofKind(array $imageIds, ?MediaKind $kind): array
    {
        if (null === $kind || [] === $imageIds) {
            return $imageIds;
        }

        return $this->media->matching($imageIds, new MediaCriteria(video: MediaKind::Video === $kind));
    }

    private function existingTagId(string $title): ?int
    {
        return $this->tags->titled($title)[0] ?? null;
    }

    /**
     * The image with that identifier, if the CMS owns it.
     *
     * Guards the back-office screens against reaching an image uploaded for a
     * product: the library is shared, the CMS section is not. A `$kind` asked
     * for answers null for a file of the other: a video is no image.
     */
    public function ownedImage(int $imageId, ?MediaKind $kind = null): ?MediaRecord
    {
        if (!\in_array($imageId, $this->taggedImageIds($this->tagId()), true)) {
            return null;
        }

        $image = $this->media->find($imageId);

        return null !== $kind && null !== $image && MediaKind::of($image) !== $kind ? null : $image;
    }

    /**
     * Tags an image carries, other than the one marking it as CMS content.
     *
     * @return list<string>
     */
    public function tagsOf(int $imageId): array
    {
        $tagIds = $this->tags->tagsOf([$imageId])[$imageId] ?? [];
        $titles = [];
        $cmsTag = $this->tagId();

        foreach ($this->tags->findMany($tagIds) as $tagId => $tag) {
            if ($tagId === $cmsTag) {
                continue;
            }

            $title = $this->titleOf($tag->titles);

            if (null !== $title && '' !== $title) {
                $titles[] = $title;
            }
        }

        sort($titles);

        return $titles;
    }

    /**
     * Gives an image one more tag, created on first use; a tag it carries
     * already is left as it is.
     */
    public function addTag(int $imageId, string $title): void
    {
        $title = trim($title);

        if ('' === $title) {
            return;
        }

        $tagId = $this->tagIdFor($title);

        if (!\in_array($tagId, $this->tags->tagsOf([$imageId])[$imageId] ?? [], true)) {
            $this->tags->link($imageId, $tagId);
        }
    }

    /**
     * Takes a tag off an image. The tag that marks it as CMS content stays.
     */
    public function removeTag(int $imageId, string $title): void
    {
        $tagId = $this->existingTagId(trim($title));

        if (null === $tagId || $tagId === $this->tagId()) {
            return;
        }

        $this->tags->unlink($imageId, $tagId);
    }

    /**
     * Replaces the tags of an image, keeping the one that marks it as CMS
     * content. Tags are created on first use.
     *
     * @param list<string> $titles
     */
    public function retag(int $imageId, array $titles): void
    {
        $keep = [$this->tagId()];

        foreach ($titles as $title) {
            $title = trim($title);

            if ('' === $title) {
                continue;
            }

            $keep[] = $this->tagIdFor($title);
        }

        $keep = array_unique($keep);
        $carried = $this->tags->tagsOf([$imageId])[$imageId] ?? [];

        foreach (array_diff($carried, $keep) as $tagId) {
            $this->tags->unlink($imageId, $tagId);
        }

        foreach (array_diff($keep, $carried) as $tagId) {
            $this->tags->link($imageId, $tagId);
        }
    }

    /**
     * @param list<int> $imageIds
     *
     * @return list<int>
     */
    private function matching(array $imageIds, string $search): array
    {
        // What an editor remembers of an image: its name, what it shows or its
        // caption. The stored file name is random; the uploaded one is the
        // first title.
        $found = $this->media->matching($imageIds, new MediaCriteria(text: $search));

        foreach ($this->tags->titledLike($search) as $tagId) {
            $found = array_merge($found, $this->taggedImageIds($tagId));
        }

        return array_values(array_intersect(
            array_map('intval', $imageIds),
            array_unique($found),
        ));
    }

    /**
     * @return list<int>
     */
    private function taggedImageIds(int $tagId): array
    {
        return $this->tags->recordsTagged($tagId);
    }

    private function tagId(): int
    {
        return $this->tagIdFor(self::TAG);
    }

    private function tagIdFor(string $title): int
    {
        return $this->tags->titled($title)[0] ?? $this->tags->create([$this->locale() => $title], self::TAG_COLOUR);
    }

    /**
     * The title of a tag in the language edited, then in the default one.
     *
     * @param array<string, string> $titles by locale
     */
    private function titleOf(array $titles): ?string
    {
        return $titles[$this->locale()] ?? $titles[$this->languages->default()->locale] ?? null;
    }

    /**
     * The alternative text of an image in a language, trimmed of spaces as the
     * library reads a blank one.
     */
    private function alternativeText(MediaRecord $image, string $locale): string
    {
        return trim((string) $image->textsIn($locale)->alt, ' ');
    }

    /**
     * @param list<string> $urls
     *
     * @return array<string, int> the library id each `/image-library/` address points at, by address
     */
    private function idsByUrl(array $urls): array
    {
        $idsByUrl = [];

        foreach ($urls as $url) {
            if (1 === preg_match('#^/image-library/(\d+)/#', $url, $matches)) {
                $idsByUrl[$url] = (int) $matches[1];
            }
        }

        return $idsByUrl;
    }
}
