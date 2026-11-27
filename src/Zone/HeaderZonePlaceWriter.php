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

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Partial\PartialRenderer;
use OpenStudio\CmsBundle\Theme\Place\PlaceOrder;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Draws the header zone of the CMS where a theme fires `layout.header.bottom`
 * (Flexy does on every page, the shop's included).
 *
 * Nothing is drawn until an editor publishes the zone, so there is no setting
 * to turn on. A language with no published zone draws nothing: a banner in
 * another language on every page would be the wrong text.
 */
#[AsTaggedItem(priority: PlaceOrder::HEADER_ZONE)]
final readonly class HeaderZonePlaceWriter implements PlaceWriter
{
    public const string HOOK = 'layout.header.bottom';

    public function __construct(
        private HeaderZoneReader $zone,
        private PartialRenderer $partials,
        private Languages $languages,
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

        $locale = $this->languages->visitor()->locale;
        $html = $this->zone->publishedHtml((string) $locale);

        if (null === $html) {
            return '';
        }

        // Its live content (a form, a menu) is drawn when the page is served, as on a page.
        return '<div class="cms-zone cms-zone--header">'.$this->partials->substitute($html, (string) $locale).'</div>';
    }
}
