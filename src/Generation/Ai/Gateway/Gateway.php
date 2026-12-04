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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * The gateway to the model, owned by the product: a host gives one, on the AI layer it has.
 *
 * Both methods raise a GatewayRefusal for what the host refuses or fails (budget, rate, jurisdiction, usage off, key,
 * provider, unknown usage, guardrail, anything else), never the exception of the host nor the text of the provider
 * (the exception of the host is the `previous` of the refusal). Any other exception is not the AI layer's and passes.
 */
interface Gateway
{
    /**
     * @throws GatewayRefusal
     */
    public function complete(GatewayRequest $request): GatewayResponse;

    /**
     * The events come in order: any number of StreamText (and StreamProgress for an event of the host that is neither
     * text nor end), then exactly one StreamEnd, the last, which carries the whole response. A stream cut half way raises its GatewayRefusal while it is iterated, after the texts already given;
     * a refusal that comes before the first text is raised by the same iteration.
     *
     * @return iterable<StreamText|StreamEnd|StreamProgress>
     *
     * @throws GatewayRefusal
     */
    public function stream(GatewayRequest $request): iterable;
}
