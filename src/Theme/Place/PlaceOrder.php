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

namespace OpenStudio\CmsBundle\Theme\Place;

/**
 * The order in which the writers of the places write, highest first: one table for every writer of every place, in the
 * core, so that two writers of a place never race on a priority they picked apart.
 *
 * `layout.head.bottom` reads scripts then stylesheets, `layout.body.bottom` the edit button, the embed script, then the
 * scripts. A writer of an adapter takes a number from here as well.
 */
final class PlaceOrder
{
    public const int EDIT_BUTTON = 50;
    public const int EMBED_SCRIPT = 40;
    public const int SCRIPTS = 30;
    public const int SITE_STYLES = 20;
    public const int CONSENT = 10;
    public const int HEADER_ZONE = 10;
    public const int FOOTER_MENU = 10;
    public const int ITEM_CONTENT = 10;
}
