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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;

/**
 * The gateway of a Symfony host without the AI (no `openstudio_cms.ai`, or no `symfony/ai-platform`): every call is
 * refused as a usage that is turned off, the answer NoGeneratorAvailability gives the screens before they offer a
 * button. The services of the core that ask for a gateway (the generator of the texts) still exist, and say why
 * nothing is written.
 */
final readonly class NoGateway implements Gateway
{
    public function complete(GatewayRequest $request): GatewayResponse
    {
        throw GatewayRefusal::usageOff();
    }

    public function stream(GatewayRequest $request): iterable
    {
        return self::refused();
    }

    /**
     * A stream that raises its refusal at the first iteration, as the port says of a refusal that comes before the
     * first text.
     *
     * @return \Generator<never>
     */
    private static function refused(): \Generator
    {
        yield from [];

        throw GatewayRefusal::usageOff();
    }
}
