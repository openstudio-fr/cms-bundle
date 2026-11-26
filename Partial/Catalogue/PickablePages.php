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

namespace TheliaCMS\Partial\Catalogue;

use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;

/**
 * The pages of the CMS a block may point at, searched by their title: a site
 * holds too many of them for a select. The models of the page templates and
 * the pages in the bin are none of them.
 */
final readonly class PickablePages
{
    /** Enough to find a page by a few letters of its title, short enough to read. */
    public const int LIMIT = 20;

    public function __construct(
        private PageReportRows $rows,
    ) {
    }

    /**
     * Pages whose title in the language, or the title of a page above them,
     * holds the text, in the order of the tree: each page under its parent,
     * so a section brings its pages. The pages left out are those the field cannot take, such as a page and
     * the pages under it when its parent is chosen.
     *
     * @param list<int> $leftOut
     *
     * @return list<PickableItem>
     */
    public function search(string $text, string $locale, array $leftOut = []): array
    {
        return $this->rows->pickable($text, $locale, $leftOut, self::LIMIT);
    }

    /**
     * How many pages the search matches, of which it answers the first.
     *
     * @param list<int> $leftOut
     */
    public function total(string $text, string $locale, array $leftOut = []): int
    {
        return $this->rows->countPickable($text, $locale, $leftOut);
    }

    /**
     * The page a block already points at, online or not, so the editor can say
     * it went offline rather than show an empty setting. A page in the bin is
     * found too: the list under it is empty until it comes back.
     */
    public function find(int $id, string $locale): ?PickableItem
    {
        return $this->rows->pickablePage($id, $locale);
    }
}
