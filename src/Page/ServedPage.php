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

/**
 * The request attributes that say which page a request is serving, the same on every host.
 */
final class ServedPage
{
    /** The head of the page (`PageHead`), computed once. */
    public const string HEAD = '_cms_page_head';

    /** The id of the page being served. */
    public const string PAGE = '_cms_served_page_id';

    /** The id of the page served in the place of the address asked for (the page configured for a missing address). */
    public const string STAND_IN = '_cms_stand_in_page_id';
}
