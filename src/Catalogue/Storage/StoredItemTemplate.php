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

namespace OpenStudio\CmsBundle\Catalogue\Storage;

/**
 * A catalogue item and the code of the page template it follows, as the storage keeps them.
 */
final readonly class StoredItemTemplate
{
    public function __construct(
        public string $itemType,
        public int $itemId,
        public string $pageType,
    ) {
    }
}
