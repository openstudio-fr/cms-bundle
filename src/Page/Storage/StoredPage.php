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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * A row of `cms_page` as the storage keeps it, every column, dates as `DateTimeImmutable` in the time zone of PHP
 * (Storage\StoredTime). Nothing is derived from the row except the rule of what is online.
 *
 * The texts of the page are in the table of the languages: StoredPageTexts.
 */
final readonly class StoredPage
{
    public function __construct(
        public int $id,
        public int $parent,
        public int $position,
        public int $visible,
        public string $pageType,
        public int $model,
        public ?string $contentKind,
        public int $titleBand,
        public ?string $fields,
        public ?int $imageId,
        public ?int $tagId,
        public ?\DateTimeImmutable $publishAt,
        public ?\DateTimeImmutable $unpublishAt,
        public ?\DateTimeImmutable $deletedAt,
        public ?int $createdBy,
        public ?int $updatedBy,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Whether a visitor may be served the page at this instant, the content set aside: visible, out of the bin, inside
     * its publication window, and an ordinary page (the model of a type and the hidden pages of a kind are not pages
     * of the site, even visible).
     */
    public function isLive(\DateTimeInterface $now): bool
    {
        return self::liveAt($this->deletedAt, $this->visible, $this->model, $this->publishAt, $this->unpublishAt, $now);
    }

    /**
     * The rule itself, for the callers that hold the columns in another form.
     */
    public static function liveAt(?\DateTimeInterface $deletedAt, ?int $visible, ?int $model, ?\DateTimeInterface $publishAt, ?\DateTimeInterface $unpublishAt, \DateTimeInterface $now): bool
    {
        if (null !== $deletedAt || 1 !== $visible || 0 !== $model) {
            return false;
        }

        if (null !== $publishAt && $publishAt > $now) {
            return false;
        }

        return null === $unpublishAt || $unpublishAt > $now;
    }
}
