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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamProgress;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;

/**
 * The gateway of the core as the tests see it, on no AI layer: answers queued in advance, every request kept. It
 * takes the place of FakeAiGateway on the port, with the same methods.
 *
 * An answer queued with answer() or streamed() is consumed by either method, in order. A queued Throwable is thrown
 * instead, by the first iteration for a stream. A stream queued with cutAfter() gives its texts and then fails.
 */
final class ScriptedGateway implements Gateway
{
    /** @var list<GatewayResponse|list<StreamText|StreamEnd>|\Throwable|array{cut: list<StreamText|StreamProgress>, failure: \Throwable}> */
    private array $queue = [];

    /** @var list<GatewayRequest> every request received, in order */
    public array $requests = [];

    private ?\Closure $meanwhile = null;

    /**
     * @param array<string, mixed>|null                                  $data      never read by the core, kept so that a call of FakeAiGateway::response() moves over as it stands
     * @param list<\OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall> $toolCalls
     */
    public static function response(
        string $text = '',
        ?array $data = null,
        array $toolCalls = [],
        ?FinishReason $finishReason = null,
        int $logId = 1,
        ?Provenance $provenance = null,
        int $outputTokens = 5,
    ): GatewayResponse {
        return new GatewayResponse(
            $text,
            'fake-model',
            $finishReason ?? ([] === $toolCalls ? FinishReason::Completed : FinishReason::ToolCalls),
            10,
            $outputTokens,
            0,
            0,
            '0.00100000',
            $logId,
            $provenance,
            $toolCalls,
        );
    }

    public static function provenance(string $usageId = 'theliacms.page_generation', int $logId = 1): Provenance
    {
        return Provenance::fromStored([
            'ai_generated' => true,
            'usage' => $usageId,
            'model' => 'fake-model',
            'generated_at' => '2026-10-28T10:00:00+00:00',
            'log_id' => $logId,
        ]);
    }

    public function answer(GatewayResponse|\Throwable $answer): self
    {
        $this->queue[] = $answer;

        return $this;
    }

    /**
     * Queues a stream: a text event for every piece, then the end with the response.
     *
     * @param list<string> $deltas
     */
    public function streamed(array $deltas, GatewayResponse $response): self
    {
        $this->queue[] = [...array_map(static fn (string $text): StreamText => new StreamText($text), $deltas), new StreamEnd($response)];

        return $this;
    }

    /**
     * Queues a stream of the events given, whatever they are: a stream that ends without its last event.
     *
     * @param list<StreamText|StreamEnd|StreamProgress> $events
     */
    public function streamOf(array $events): self
    {
        $this->queue[] = $events;

        return $this;
    }

    /**
     * Queues a stream that gives a text for every piece and then fails, as a provider dropping half way does. A stream
     * of tool calls alone is cut with no text and the calls given: each one reaches the reader as a StreamProgress (the
     * host's event for a call received), after the texts.
     *
     * @param list<string>                                               $deltas
     * @param list<\OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall> $toolCalls
     */
    public function cutAfter(array $deltas, GatewayRefusal $failure, array $toolCalls = []): self
    {
        $this->queue[] = ['cut' => [...array_map(static fn (string $text): StreamText => new StreamText($text), $deltas), ...array_map(static fn (): StreamProgress => new StreamProgress(), $toolCalls)], 'failure' => $failure];

        return $this;
    }

    public function complete(GatewayRequest $request): GatewayResponse
    {
        $this->requests[] = $request;
        $answer = $this->next();

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        if (\is_array($answer) && isset($answer['cut'])) {
            throw $answer['failure'];
        }

        if (\is_array($answer)) {
            foreach ($answer as $event) {
                if ($event instanceof StreamEnd) {
                    return $event->response;
                }
            }

            throw new \LogicException('The queued stream holds no end to answer complete() with.');
        }

        return $answer;
    }

    public function stream(GatewayRequest $request): iterable
    {
        $this->requests[] = $request;
        $answer = $this->next();

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        if ($answer instanceof GatewayResponse) {
            $answer = [new StreamEnd($answer)];
        }

        if (isset($answer['cut'])) {
            yield from $answer['cut'];

            throw $answer['failure'];
        }

        $ended = false;

        foreach ($answer as $event) {
            $ended = $ended || $event instanceof StreamEnd;

            yield $event;
        }

        if (!$ended) {
            throw GatewayRefusal::endedWithoutItsEnd();
        }
    }

    public function remaining(): int
    {
        return \count($this->queue);
    }

    /**
     * Runs once, when the next answer is handed out: what happens on the site while the model writes.
     */
    public function meanwhile(\Closure $sideEffect): self
    {
        $this->meanwhile = $sideEffect;

        return $this;
    }

    /**
     * @return GatewayResponse|list<StreamText|StreamEnd>|\Throwable|array{cut: list<StreamText>, failure: \Throwable}
     */
    private function next(): GatewayResponse|array|\Throwable
    {
        if (null !== $this->meanwhile) {
            $sideEffect = $this->meanwhile;
            $this->meanwhile = null;
            $sideEffect();
        }

        if ([] === $this->queue) {
            throw new \LogicException(\sprintf('The scripted gateway has no answer left for request %d.', \count($this->requests)));
        }

        return array_shift($this->queue);
    }
}
