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

namespace App\Place;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;

/**
 * A writer of the application, for a place of its own: the tag is autoconfigured, so an application adds a place by
 * implementing the interface.
 */
final class ProbePlaceWriter implements PlaceWriter
{
    public const string PLACE = 'probe.place';

    public function writes(string $place): bool
    {
        return self::PLACE === $place || str_starts_with($place, 'cmspage.');
    }

    public function write(string $place, array $parameters): string
    {
        // The places of a page template: one mark each, with the page it was fired for.
        if (self::PLACE !== $place) {
            $page = $parameters['page'] ?? null;

            return \sprintf('<i data-place="%s" data-page="%d"></i>', $place, \is_object($page) && isset($page->id) ? $page->id : 0);
        }

        return '<b>Hello</b> '.htmlspecialchars((string) ($parameters['who'] ?? 'nobody'), \ENT_QUOTES);
    }
}
