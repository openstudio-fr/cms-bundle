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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;

/**
 * The generator on a Symfony host that has the AI configured (`openstudio_cms.ai`): a usage of the catalogue is available
 * when a model is set for it or for its range. A usage nobody declared is never available.
 */
final readonly class PlatformGeneratorAvailability implements GeneratorAvailability
{
    public function __construct(
        private AiConfiguration $configuration,
    ) {
    }

    public function isAvailable(string $usage): bool
    {
        foreach (GeneratorUsages::all() as $declared) {
            if ($declared->id === $usage) {
                return null !== $this->configuration->modelFor($declared);
            }
        }

        return false;
    }
}
