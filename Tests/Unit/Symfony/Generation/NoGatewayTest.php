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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Symfony\Generation\NoGateway;
use PHPUnit\Framework\TestCase;

/**
 * The gateway of a Symfony host without the AI: every call refused as a usage turned off, a stream at its first event
 * as the port says of a refusal before the first text.
 */
final class NoGatewayTest extends TestCase
{
    public function testACallIsRefusedAsAUsageTurnedOff(): void
    {
        try {
            (new NoGateway())->complete(self::request());
            self::fail('The call was answered.');
        } catch (GatewayRefusal $refusal) {
            self::assertSame(RefusalKind::UsageOff, $refusal->kind);
            self::assertNull($refusal->logId, 'No call, no line of a log.');
        }
    }

    public function testAStreamIsRefusedAtItsFirstEventNotWhenItIsAsked(): void
    {
        $stream = (new NoGateway())->stream(self::request());

        try {
            foreach ($stream as $event) {
                self::fail('The stream gave an event.');
            }

            self::fail('The stream ended.');
        } catch (GatewayRefusal $refusal) {
            self::assertSame(RefusalKind::UsageOff, $refusal->kind);
        }
    }

    private static function request(): GatewayRequest
    {
        return new GatewayRequest(GeneratorUsages::TEXT, [GatewayMessage::user('Write.')]);
    }
}
