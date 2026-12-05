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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use PHPUnit\Framework\TestCase;

final class GatewayRequestTest extends TestCase
{
    public function testARequestWithNoMessageIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GatewayRequest('theliacms.text', []);
    }
}
