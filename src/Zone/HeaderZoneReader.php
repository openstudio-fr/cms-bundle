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

namespace OpenStudio\CmsBundle\Zone;

use OpenStudio\CmsBundle\Page\Storage\PageContentRows;

/**
 * The published document of the header zone in a language, in one query.
 *
 * It names `model = 2` and the kind `header` on purpose: the one read of
 * pages that wants the zone, where every other leaves it out. Not `PublishedPageRepository::find()`,
 * which reads the page, its tag, its fields and its images: this runs on
 * every page view of the site.
 */
final readonly class HeaderZoneReader
{
    public function __construct(
        private PageContentRows $contentRows,
    ) {
    }

    public function publishedHtml(string $locale): ?string
    {
        $html = $this->contentRows->publishedHtmlOfKind($locale, HeaderZone::MODEL, HeaderZone::KIND);

        return null !== $html && '' !== trim($html) ? $html : null;
    }
}
