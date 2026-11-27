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

namespace OpenStudio\CmsBundle\Menu;

/**
 * An item of the catalogue a menu entry points at, as the entry needs it, in one language.
 */
final readonly class CatalogueMenuTarget
{
    /**
     * @param string      $title   the title in the language, untrimmed
     * @param bool        $visible whether the item is online
     * @param string|null $url     the address of the item in the language; read only for a visible item, null when it has none
     */
    public function __construct(
        public string $title,
        public bool $visible,
        public ?string $url,
    ) {
    }
}
