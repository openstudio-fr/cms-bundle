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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamProgress;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GatewayContract;
use OpenStudio\CmsBundle\Tests\Support\Gateway\HostAnswer;
use OpenStudio\CmsBundle\Tests\Support\Gateway\HostFailure;
use OpenStudio\CmsBundle\Tests\Support\Gateway\ReceivedCall;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;

/**
 * The double the unit tests of the core use in place of the gateway holds to the contract of the AI port, as the adapters do.
 */
final class ScriptedGatewayContractTest extends TestCase
{
    use GatewayContract;

    private ScriptedGateway $host;

    protected function setUp(): void
    {
        $this->host = new ScriptedGateway();
    }

    protected function gateway(): Gateway
    {
        return $this->host;
    }

    protected function hostAnswers(HostAnswer|HostFailure ...$script): void
    {
        foreach ($script as $step) {
            $this->host->answer($step instanceof HostAnswer ? $this->response($step) : $this->refusal($step));
        }
    }

    protected function hostStreams(array $deltas, HostAnswer $end): void
    {
        $this->host->streamed($deltas, $this->response($end));
    }

    protected function hostCutsAfter(array $deltas, HostFailure $failure): void
    {
        $this->host->cutAfter($deltas, $this->refusal($failure));
    }

    protected function hostEndsWithoutAnEnd(array $deltas): void
    {
        $this->host->streamOf(array_map(static fn (string $text): StreamText => new StreamText($text), $deltas));
    }

    protected function hostStreamsAnEventThatIsNeitherTextNorEnd(string $text, HostAnswer $end): void
    {
        $this->host->streamOf([new StreamText($text), new StreamProgress(), new StreamEnd($this->response($end))]);
    }

    protected function received(): array
    {
        return array_map(static fn (GatewayRequest $request): ReceivedCall => new ReceivedCall(
            $request->usage,
            $request->system,
            array_map(static fn ($message): array => [
                'role' => strtolower($message->role->name),
                'content' => $message->content,
                'callId' => $message->callId,
                'toolCallIds' => array_map(static fn ($call): string => $call->id, null === $message->answered ? [] : $message->answered->toolCalls),
            ], $request->messages),
            array_map(static fn ($text): array => ['source' => $text->source->name, 'reference' => $text->reference, 'content' => $text->content], $request->untrusted),
            $request->schema?->name,
            array_map(static fn ($tool): array => ['name' => $tool->name, 'description' => $tool->description, 'schema' => $tool->inputSchema], $request->tools),
            $request->maxOutputTokens,
            $request->effort,
            $request->correlationId,
            $request->systemActor,
        ), $this->host->requests);
    }

    private function response(HostAnswer $answer): GatewayResponse
    {
        return new GatewayResponse(
            $answer->text,
            $answer->model,
            $answer->finish,
            $answer->inputTokens,
            $answer->outputTokens,
            $answer->cacheReadTokens,
            $answer->cacheWriteTokens,
            $answer->cost,
            $answer->logId,
            null === $answer->provenance ? null : Provenance::fromStored($answer->provenance),
            $answer->toolCalls,
        );
    }

    private function refusal(HostFailure $failure): GatewayRefusal
    {
        $previous = new \RuntimeException(HostFailure::PROVIDER_TEXT);

        return match ($failure->kind) {
            RefusalKind::Budget => GatewayRefusal::budget($failure->logId, $previous),
            RefusalKind::RateLimit => GatewayRefusal::rateLimit($failure->logId, $previous),
            RefusalKind::Jurisdiction => GatewayRefusal::jurisdiction($failure->logId, $previous),
            RefusalKind::UsageOff => GatewayRefusal::usageOff($failure->logId, $previous),
            RefusalKind::KeyUnreadable => GatewayRefusal::keyUnreadable($failure->logId, $previous),
            RefusalKind::ProviderDown => GatewayRefusal::providerDown($failure->retryable, $failure->logId, $previous),
            RefusalKind::UnknownUsage => GatewayRefusal::unknownUsage($failure->logId, $previous),
            RefusalKind::BlockedByGuardrail => GatewayRefusal::blockedByGuardrail((string) $failure->guardrail, $failure->reason, $failure->logId, $previous),
            RefusalKind::Failure => GatewayRefusal::failure($failure->logId, $previous),
        };
    }

    public function testAnAnswerWithNoCostOrNoLineOfLogIsUnknownNeverZero(): void
    {
        $this->hostAnswers(new HostAnswer('x', cost: null, logId: null));

        $response = $this->gateway()->complete(new GatewayRequest('theliacms.text', [GatewayMessage::user('x')]));

        self::assertNull($response->cost);
        self::assertNull($response->logId);
    }

    public function testTheResponsesItBuildsHaveTheDefaultsOfTheFakeOfTheAiLayer(): void
    {
        $plain = ScriptedGateway::response('x');
        $calling = ScriptedGateway::response('', toolCalls: [new \OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall('c', 'n', [])], logId: 3, outputTokens: 9);

        self::assertSame(['fake-model', FinishReason::Completed, 10, 5, '0.00100000', 1], [$plain->model, $plain->finish, $plain->inputTokens, $plain->outputTokens, $plain->cost, $plain->logId]);
        self::assertSame([FinishReason::ToolCalls, 3, 9], [$calling->finish, $calling->logId, $calling->outputTokens]);
        self::assertSame('theliacms.page_generation', ScriptedGateway::provenance()->toArray()['usage']);
    }
}
