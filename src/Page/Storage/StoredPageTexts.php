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
 * The texts of a page in one language, the columns of `cms_page_i18n`. A language the page has no row for reads as
 * nulls, the two robots flags at 0: no other language answers for it.
 */
final readonly class StoredPageTexts
{
    public function __construct(
        public string $locale,
        public ?string $title = null,
        public ?string $slug = null,
        public ?string $fixedUrl = null,
        public ?string $chapo = null,
        public ?string $description = null,
        public ?string $metaTitle = null,
        public ?string $metaDescription = null,
        public ?string $ogTitle = null,
        public ?string $ogDescription = null,
        public ?int $ogImageId = null,
        public ?string $twitterCard = null,
        public ?string $canonical = null,
        public int $noindex = 0,
        public int $nofollow = 0,
        public ?string $translatedFields = null,
    ) {
    }
}
