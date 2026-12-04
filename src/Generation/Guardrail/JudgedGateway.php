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

namespace OpenStudio\CmsBundle\Generation\Guardrail;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;

/**
 * The gateway of a host whose AI layer runs no guardrail of the product (Symfony): the judge of joined files runs
 * before the call it judges, where the catalogue of the usages declares it in `block` mode (the pages and the
 * components) and the settings of the host do not leave it out. A file that reads as instructions, or a judge that
 * gives no verdict of material (unavailable, outside the jurisdiction, cut short), refuses the call before it is paid
 * for: a refusal of the kind "blocked by a guardrail", with the name of the judge and the reason of its verdict, the
 * one the AI layer of Thelia gives. A refusal of the judge that is not an unavailability (a failure) goes up as it came.
 *
 * Thelia does not take it: its AI layer runs the judge from the usage it is declared on.
 */
final readonly class JudgedGateway implements Gateway
{
    public function __construct(
        private Gateway $inner,
        private ReferenceFileJudge $judge,
        private ReferenceFileJudging $settings,
    ) {
    }

    public function complete(GatewayRequest $request): GatewayResponse
    {
        $this->guard($request);

        return $this->inner->complete($request);
    }

    public function stream(GatewayRequest $request): iterable
    {
        return $this->judgedStream($request);
    }

    /**
     * The judge runs at the first iteration, so a refusal comes before the first text, as the port says.
     *
     * @return \Generator<mixed>
     */
    private function judgedStream(GatewayRequest $request): \Generator
    {
        $this->guard($request);

        yield from $this->inner->stream($request);
    }

    /**
     * @throws GatewayRefusal
     */
    private function guard(GatewayRequest $request): void
    {
        if (!$this->declaresTheJudge($request->usage) || $this->settings->leavesTheJudgeOut($request->usage)) {
            return;
        }

        $verdict = $this->judge->judgeRequest($request);

        if (!$verdict->passes()) {
            throw GatewayRefusal::blockedByGuardrail(ReferenceFileJudge::NAME, $verdict->value);
        }
    }

    /**
     * Whether the catalogue of the usages lists the judge on this usage, in `block` mode; an unknown usage is the
     * inner gateway's to refuse.
     */
    private function declaresTheJudge(string $usage): bool
    {
        try {
            return 'block' === (GeneratorUsages::get($usage)->guardrails[ReferenceFileJudge::NAME] ?? null);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
