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

namespace App\Tests\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformGateway;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The contract of the AI port on a Symfony application: the gateway of the bundle on the simulated platform of
 * `symfony/ai-platform` (`DEMO_AI=mock`). The host side is the platform: what it answers is a result it was given, what
 * reached it is read back in the message bag and the options of the call, and the usage and the correlation id of each
 * call are read from its line in the usage log.
 *
 * Proper to Thelia, where its AI layer has them: the budget, the jurisdiction and the guardrail, which `symfony/ai-platform`
 * has no equivalent of. Proper to this host: no price (the cost is unknown), the line of the log as the log id, the mark
 * written by the gateway, no effort and no system actor (nothing of the bridge takes them).
 */
final class PlatformGatewayContractTest extends KernelTestCase
{
    use PlaysTheGatewayContractOnThePlatform;

    protected function wiredGatewayOfTheCase(): Gateway
    {
        return $this->wiredGateway();
    }

    protected function inFrontOf(PlatformGateway $platform): Gateway
    {
        return $platform;
    }

    protected function theJudgeRefuses(): void
    {
        throw new \LogicException('The platform alone runs no guardrail.');
    }

    protected function hostCanRefuseAs(RefusalKind $kind): bool
    {
        return !\in_array($kind, [RefusalKind::Budget, RefusalKind::Jurisdiction, RefusalKind::BlockedByGuardrail], true);
    }
}
