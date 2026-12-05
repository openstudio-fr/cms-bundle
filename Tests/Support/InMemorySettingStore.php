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

use OpenStudio\CmsBundle\Settings\SettingStore;

/**
 * The settings held in memory, for the unit tests of the code that reads them.
 */
final class InMemorySettingStore implements SettingStore
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(
        private array $values = [],
    ) {
    }

    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function set(string $name, string $value): void
    {
        $this->values[$name] = $value;
    }

    public function delete(string $name): void
    {
        unset($this->values[$name]);
    }
}
