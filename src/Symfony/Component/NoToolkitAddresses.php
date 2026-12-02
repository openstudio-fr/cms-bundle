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

namespace OpenStudio\CmsBundle\Symfony\Component;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;

/**
 * No toolkit on a Symfony host: the screens of the components draw no link to one.
 */
final readonly class NoToolkitAddresses implements ToolkitAddresses
{
    public function url(): ?string
    {
        return null;
    }

    public function component(string $name): ?string
    {
        return null;
    }
}
