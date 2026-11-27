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

namespace OpenStudio\CmsBundle\Script;

use OpenStudio\CmsBundle\Theme\Place\PlaceOrder;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Writes the third-party snippets into the theme, at the place each one asks
 * for.
 *
 * This is what replaces pasting a tag into the theme by hand: the same snippets
 * are on every page, removing one is a click, and the ones that need consent
 * are held back on their own rather than by whoever remembers to.
 */
#[AsTaggedItem(priority: PlaceOrder::SCRIPTS)]
final readonly class ScriptPlaceWriter implements PlaceWriter
{
    public function __construct(
        private ScriptRenderer $renderer,
    ) {
    }

    public function writes(string $place): bool
    {
        return null !== $this->placementFor($place);
    }

    public function write(string $place, array $parameters): string
    {
        $placement = $this->placementFor($place);

        return null === $placement ? '' : $this->renderer->render($placement);
    }

    private function placementFor(string $place): ?ScriptPlacement
    {
        foreach (ScriptPlacement::cases() as $placement) {
            if ($placement->hook() === $place) {
                return $placement;
            }
        }

        return null;
    }
}
