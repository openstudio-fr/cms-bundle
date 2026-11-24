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
 * What a page is created with: the columns of `cms_page`, the defaults of the table for the ones a caller leaves out.
 * The dates of creation and of change are not here: the repository stamps them from the clock of the core.
 */
final readonly class NewPage
{
    public function __construct(
        public int $parent = 0,
        public int $position = 0,
        public int $visible = 1,
        public string $pageType = 'default',
        public int $model = 0,
        public ?string $contentKind = null,
        public int $titleBand = 1,
        public ?string $fields = null,
        public ?int $imageId = null,
        public ?int $tagId = null,
        public ?\DateTimeInterface $publishAt = null,
        public ?\DateTimeInterface $unpublishAt = null,
        public ?int $createdBy = null,
    ) {
    }
}
