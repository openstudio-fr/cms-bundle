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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;

/**
 * The generator of a host as a test sets it: there or not, its reasons to be unavailable, the address of its settings.
 */
final readonly class InMemoryGeneratorSettingsHost implements GeneratorSettingsHost
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        private bool $has = true,
        private array $reasons = [],
        private ?string $address = '/ai-settings',
    ) {
    }

    public function hasGenerator(): bool
    {
        return $this->has;
    }

    public function unavailableReasons(): array
    {
        return $this->reasons;
    }

    public function settingsAddress(): ?string
    {
        return $this->address;
    }
}
