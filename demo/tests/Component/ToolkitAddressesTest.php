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

namespace App\Tests\Component;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Symfony\Component\NoToolkitAddresses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use TheliaCMS\Tests\Contract\Component\ToolkitAddressesContract;

/**
 * The address of the toolkit on a Symfony application: the host has none, so the screens of the components draw no link
 * to one.
 */
final class ToolkitAddressesTest extends KernelTestCase
{
    use ToolkitAddressesContract;

    protected function toolkit(): ToolkitAddresses
    {
        $toolkit = self::getContainer()->get('test.'.ToolkitAddresses::class);
        self::assertInstanceOf(NoToolkitAddresses::class, $toolkit);

        return $toolkit;
    }

    protected function expectedUrl(): ?string
    {
        return null;
    }
}
