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

namespace OpenStudio\CmsBundle\Tests\Contract\Component;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;

/**
 * The contract of the address of the toolkit, written once and run with each host: the page of the toolkit is the
 * address the host says (expectedUrl(): null where the host has none), and a component is addressed on that page, by an
 * anchor named after it, or nowhere when the page is nowhere.
 */
trait ToolkitAddressesContract
{
    abstract protected function toolkit(): ToolkitAddresses;

    abstract protected function expectedUrl(): ?string;

    public function testThePageOfTheToolkitIsTheOneTheHostServes(): void
    {
        self::assertSame($this->expectedUrl(), $this->toolkit()->url());
    }

    public function testAComponentIsAddressedOnThePageOfTheToolkitByItsName(): void
    {
        $url = $this->toolkit()->url();

        if (null === $url) {
            self::assertNull($this->toolkit()->component('Partial:cms-form'));
            self::assertNull($this->toolkit()->component('Layouts:CrossSelling:Base'));

            return;
        }

        self::assertSame($url.'#partial-cms-form', $this->toolkit()->component('Partial:cms-form'));
        self::assertSame($url.'#layouts-crossselling-base', $this->toolkit()->component('Layouts:CrossSelling:Base'));
        self::assertNotSame($this->toolkit()->component('Partial:cms-form'), $this->toolkit()->component('Layouts:CrossSelling:Base'));
    }
}
