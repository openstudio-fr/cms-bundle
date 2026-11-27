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
 * One language a page is advertised in: its locale, the code a crawler reads
 * (`fr-FR`, as the sitemap writes it) and the absolute address of the page there.
 */
final readonly class PageHeadAlternate
{
    public function __construct(
        public string $locale,
        public string $hreflang,
        public string $url,
    ) {
    }
}
