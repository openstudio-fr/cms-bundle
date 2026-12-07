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

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Something that writes into a place of the theme: a position of the layout (`layout.head.top`, `layout.footer.top`,
 * `product.content`…) the theme fires and the product fills.
 *
 * The core writes the places it owns; an adapter adds its own by implementing this interface (the tag is
 * autoconfigured). The order of the writers of a place is the priority each one declares with `#[AsTaggedItem]`,
 * the numbers being those of `PlaceOrder`.
 */
#[AutoconfigureTag(PlaceWriter::TAG)]
interface PlaceWriter
{
    public const string TAG = 'openstudio_cms.place_writer';

    /** Whether this writer writes into the place. */
    public function writes(string $place): bool;

    /**
     * What this writer prints in the place, an empty string when it has nothing to say there.
     *
     * @param array<string, mixed> $parameters what the theme passes the place
     */
    public function write(string $place, array $parameters): string;
}
