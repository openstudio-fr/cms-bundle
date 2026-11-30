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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;

/**
 * No generator on a Symfony host until the AI port (step 7): the card is not drawn and its settings are neither
 * offered nor saved. Step 7 replaces this class.
 */
final readonly class NoGeneratorSettingsHost implements GeneratorSettingsHost
{
    public function hasGenerator(): bool
    {
        return false;
    }

    public function unavailableReasons(): array
    {
        return [];
    }

    public function settingsAddress(): ?string
    {
        return null;
    }
}
