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

namespace OpenStudio\CmsBundle\Twig;

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * The answer behind `cms_ai_available()`: whether the host serves a usage of the generator. See
 * GeneratorAvailabilityExtension.
 */
final readonly class GeneratorAvailabilityRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private GeneratorAvailability $availability,
    ) {
    }

    public function isAvailable(string $usage): bool
    {
        return $this->availability->isAvailable($usage);
    }
}
