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

namespace OpenStudio\CmsBundle\Page;

final class PageTypeInUseException extends \RuntimeException
{
    public function __construct(
        public readonly string $pageType,
        public readonly int $pages,
        public readonly int $items = 0,
    ) {
        parent::__construct(\sprintf('The page type "%s" is still used by %d page(s) and %d item(s) of the shop.', $pageType, $pages, $items));
    }
}
