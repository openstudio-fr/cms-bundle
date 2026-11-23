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

namespace OpenStudio\CmsBundle\Menu\Storage;

/**
 * What is written of an entry apart from its labels. `parent` is the id of
 * another entry of the menu, 0 for the top level; the storage does not check
 * it, nor the target.
 */
final readonly class MenuEntryValues
{
    public function __construct(
        public int $parent,
        public int $position,
        public string $targetType,
        public ?int $targetId = null,
        public ?string $url = null,
        public bool $openNewTab = false,
        public bool $visible = true,
    ) {
    }
}
