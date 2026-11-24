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
 * A language of a page the sitemap may list: published in it, not marked `noindex` in it, on a page that is visible,
 * out of the bin and ordinary. Whether the dates of the page let it be online now is isOnline().
 */
final readonly class IndexablePageLocale
{
    public function __construct(
        public int $pageId,
        public string $locale,
        public \DateTimeImmutable $publishedAt,
        public ?\DateTimeImmutable $publishAt,
        public ?\DateTimeImmutable $unpublishAt,
    ) {
    }

    public function isOnline(\DateTimeInterface $now): bool
    {
        return StoredPage::liveAt(null, 1, 0, $this->publishAt, $this->unpublishAt, $now);
    }
}
