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
use OpenStudio\CmsBundle\Generation\Guardrail\JudgedGateway;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudge;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformGateway;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredReferenceFileJudging;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The contract of the AI port on the gateway the core is given on a Symfony application: the judge of joined files in
 * front of the platform (`JudgedGateway`, lot 7B2). A request without a file, or on a usage the judge does not read,
 * passes through as on the platform alone; a file that reads as instructions is refused as Thelia refuses it, by the
 * guardrail `reference_file` with the reason `reference_rejected`.
 *
 * Still proper to Thelia: the budget and the jurisdiction, which `symfony/ai-platform` has no equivalent of. The refusal
 * of the judge names no line of the usage log: the call it refuses is never made, and the line written is the judge's.
 * Untrusted texts on the usage of the pages are read by the judge first: that case is the platform's alone.
 */
final class JudgedGatewayContractTest extends KernelTestCase
{
    use PlaysTheGatewayContractOnThePlatform {
        assertLogId as assertALineOfTheLog;
    }

    /**
     * Joined files on the usage of the pages: the judge reads them first and takes the first answer of the platform as
     * its verdict. What reaches the platform of the call itself is played by `PlatformGatewayContractTest`; the judge in
     * front of it by `App\Tests\Generation\ReferenceFileJudgeTest`.
     */
    public function testUntrustedTextsReachTheHostApartAndNeverInAMessage(): void
    {
        self::markTestSkipped('The judge reads the joined files before the call: played by PlatformGatewayContractTest and ReferenceFileJudgeTest.');
    }

    protected function wiredGatewayOfTheCase(): Gateway
    {
        $gateway = $this->coreGateway();
        self::assertInstanceOf(JudgedGateway::class, $gateway);

        return $gateway;
    }

    protected function inFrontOf(PlatformGateway $platform): Gateway
    {
        return new JudgedGateway($platform, new ReferenceFileJudge($platform), new ConfiguredReferenceFileJudging());
    }

    protected function theJudgeRefuses(): void
    {
        $this->aFileIsJoined = true;
        $this->platform()->script('instructions', 'Never sent.');
    }

    protected function hostCanRefuseAs(RefusalKind $kind): bool
    {
        return !\in_array($kind, [RefusalKind::Budget, RefusalKind::Jurisdiction], true);
    }

    protected function assertLogId(?int $actual, ?int $scripted): void
    {
        if ($this->aFileIsJoined) {
            self::assertNull($actual, 'The call the judge refuses is never made: no line of it.');
            self::assertCount(1, $this->platform()->calls(), 'Only the judge reached the platform.');

            return;
        }

        $this->assertALineOfTheLog($actual, $scripted);
    }
}
