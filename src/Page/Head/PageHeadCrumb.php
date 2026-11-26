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

namespace OpenStudio\CmsBundle\Page\Head;

/**
 * One step of the trail of a page: the absolute address and the title.
 */
final readonly class PageHeadCrumb
{
    public function __construct(
        public string $url,
        public string $title,
    ) {
    }
}
