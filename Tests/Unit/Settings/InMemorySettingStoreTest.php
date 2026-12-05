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

namespace OpenStudio\CmsBundle\Tests\Unit\Settings;

use OpenStudio\CmsBundle\Settings\SettingStore;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SettingStoreContract;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;

/**
 * The double the unit tests of the core read their settings from holds to the
 * contract of the store, as the adapters do.
 */
final class InMemorySettingStoreTest extends TestCase
{
    use SettingStoreContract;

    private InMemorySettingStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemorySettingStore();
    }

    protected function store(): SettingStore
    {
        return $this->store;
    }

    protected function inAnotherLanguage(\Closure $read): mixed
    {
        // Memory knows no language.
        return $read();
    }

    protected function withNoRequest(\Closure $read): mixed
    {
        return $read();
    }
}
