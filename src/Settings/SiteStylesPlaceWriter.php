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

namespace OpenStudio\CmsBundle\Settings;

use OpenStudio\CmsBundle\Theme\Place\PlaceOrder;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Links the stylesheets of the CMS into the head of every page.
 *
 * Three of them, and the order is the whole point of writing them from one place
 * rather than from two hooks racing on priorities: the socle of the block
 * catalogue first, the components the site made in the back office next, then
 * the choices the site made in the back office, so a
 * configured colour wins over the default of a block. The stylesheet of the
 * theme is linked before both by the theme itself, so a theme that restyles
 * the catalogue keeps the upper hand.
 *
 * The first two are scoped to the CMS markup, so linking them everywhere costs a
 * page nothing and spares the question of which pages hold CMS blocks. The site
 * styles hold the colours and the fonts of the whole site, and are not linked at
 * all while nothing is chosen.
 */
#[AsTaggedItem(priority: PlaceOrder::SITE_STYLES)]
final readonly class SiteStylesPlaceWriter implements PlaceWriter
{
    private const string HOOK = 'layout.head.bottom';

    public function __construct(
        private SiteStylesheets $stylesheets,
    ) {
    }

    public function writes(string $place): bool
    {
        return self::HOOK === $place;
    }

    public function write(string $place, array $parameters): string
    {
        if (self::HOOK !== $place) {
            return '';
        }

        return implode('', array_map(
            static fn (string $href): string => \sprintf('<link rel="stylesheet" href="%s">', htmlspecialchars($href, \ENT_QUOTES)),
            $this->stylesheets->hrefs(),
        ));
    }
}
