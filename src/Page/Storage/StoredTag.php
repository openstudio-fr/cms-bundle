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
 * A tag of the pages as the storage keeps it: its name, and its colors as given, `#rrggbb` codes or whatever a site
 * stored before (PageTagColor::fromStored() reads them).
 */
final readonly class StoredTag
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $color,
        public ?string $textColor,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
