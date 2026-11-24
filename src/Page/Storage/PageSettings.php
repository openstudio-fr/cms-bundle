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
 * The settings of a page a screen sets together: its place in the tree (not its position among its siblings, which
 * `arrange()` writes), its type, its visibility, its title band, its fields, its image and tag, and its window of
 * publication. Every column is written as given, a null included.
 */
final readonly class PageSettings
{
    public function __construct(
        public int $parent,
        public string $pageType,
        public int $visible,
        public int $titleBand,
        public ?string $fields,
        public ?int $imageId,
        public ?int $tagId,
        public ?\DateTimeInterface $publishAt,
        public ?\DateTimeInterface $unpublishAt,
        public ?int $changedBy,
    ) {
    }
}
