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

/**
 * What the settings form of a page sets, in the language being edited: the columns of `cms_page` and the texts of
 * `cms_page_i18n` but the title and the slug, which travel in the `PageDraft`.
 *
 * The defaults are the ones of a new page (`NewPage`): a page saved with none is the page the table starts from. A
 * `null` is a value the form set to none (no tag, no image), never "keep": a save that keeps what the table holds
 * hands in no form at all.
 */
final readonly class PageForm
{
    public function __construct(
        public int $parent = 0,
        public string $pageType = 'default',
        public int $visible = 1,
        public int $titleBand = 1,
        public ?int $imageId = null,
        public ?int $tagId = null,
        public ?\DateTimeInterface $publishAt = null,
        public ?\DateTimeInterface $unpublishAt = null,
        // Used by a page that is created: the model of a type is made by `createModel()`, no screen sets it on a page.
        public int $model = 0,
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
    ) {
    }
}
