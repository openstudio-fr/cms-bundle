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

namespace OpenStudio\CmsBundle\Symfony\Twig;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `theme_hook(name, parameters = {})`, the function a theme fires a place with: what the writers of the product
 * print there, nothing for a place no writer writes. Thelia has the same function; the templates of the module
 * run on both hosts.
 */
final class PlacesExtension extends AbstractExtension
{
    public function __construct(
        private readonly PlaceWriters $places,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('theme_hook', $this->write(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function write(string $place, array $parameters = []): string
    {
        return $this->places->write($place, $parameters);
    }
}
