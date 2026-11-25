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

namespace OpenStudio\CmsBundle\Page\Admin;

use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;

/**
 * Publication state of a page *for one locale* — a page is routinely published
 * in French and still a draft in English.
 */
enum PageStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case ModifiedSincePublish = 'modified';
    case Unpublished = 'unpublished';

    /**
     * The state of a page in a language: the page and its content row in that language, as the port gives them.
     */
    public static function resolve(StoredPage $page, ?StoredPageContent $content, ?\DateTimeInterface $now = null): self
    {
        $now ??= new \DateTimeImmutable();
        $publishedAt = $content?->publishedAt;

        if (null === $publishedAt) {
            return self::Draft;
        }

        if (1 !== $page->visible) {
            return self::Unpublished;
        }

        if (null !== $page->unpublishAt && $page->unpublishAt <= $now) {
            return self::Unpublished;
        }

        if (null !== $page->publishAt && $page->publishAt > $now) {
            return self::Scheduled;
        }

        // The draft was touched after the snapshot went live: what visitors see
        // is no longer what the editor last saved.
        $draftUpdatedAt = $content->updatedAt;
        if (null !== $draftUpdatedAt && $draftUpdatedAt > $publishedAt) {
            return self::ModifiedSincePublish;
        }

        return self::Published;
    }

    /**
     * The state of a content of a kind, which is no page of the site: written
     * (draft), online, or online and changed since. Its visibility and its
     * dates say whether a page is shown and mean nothing for it.
     */
    public static function resolveContent(?StoredPageContent $content): self
    {
        $publishedAt = $content?->publishedAt;

        if (null === $publishedAt) {
            return self::Draft;
        }

        $draftUpdatedAt = $content->updatedAt;

        return null !== $draftUpdatedAt && $draftUpdatedAt > $publishedAt ? self::ModifiedSincePublish : self::Published;
    }

    /**
     * What visitors read in this language: published, or published and
     * changed since, the version online being the published one.
     */
    public function isOnline(): bool
    {
        return self::Published === $this || self::ModifiedSincePublish === $this;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Scheduled',
            self::Published => 'Published',
            self::ModifiedSincePublish => 'Modified since publication',
            self::Unpublished => 'Unpublished',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            // `bg-info` puts white on cyan, which measures 1.95 to 1 and is the
            // worst piece of text on the screen. The paired class picks the
            // foreground that goes with the background.
            self::Scheduled => 'text-bg-info',
            self::Published => 'bg-success',
            self::ModifiedSincePublish => 'bg-warning text-dark',
            self::Unpublished => 'bg-dark',
        };
    }
}
