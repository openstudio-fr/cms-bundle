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

namespace OpenStudio\CmsBundle\Symfony\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamProgress;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;
use OpenStudio\CmsBundle\Symfony\Generation\AiUsageEntry;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\Stream\Delta\MetadataDelta;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;
use Symfony\Component\Clock\Clock;

/**
 * The gateway of the port on `symfony/ai-platform`: the application names a `PlatformInterface` service and a model for each
 * range of usages (`openstudio_cms.ai`), and this class asks the platform for them.
 *
 * Every call writes one line of the usage log, whether it ended or failed, and gives the id of the line as the `logId` of the
 * answer (or of the refusal). The cost is unknown (the log keeps tokens, no price). A generative usage carries the mark of
 * a generated content, written here. A request names a usage of the catalogue of the core; the model it runs on is the one
 * of the usage if the application gave one, else the one of its range, and a usage with neither is refused as turned off.
 *
 * Nothing but the errors of the AI layer is turned into a refusal: any other exception passes (the call is logged as failed).
 */
final readonly class PlatformGateway implements Gateway
{
    public function __construct(
        private PlatformInterface $platform,
        private AiConfiguration $configuration,
        private DbalAiUsageLog $log,
    ) {
    }

    public function complete(GatewayRequest $request): GatewayResponse
    {
        [$usage, $model] = $this->resolve($request);
        $prepared = PlatformRequest::of($request, false, $this->configuration->effort);

        try {
            $deferred = $this->platform->invoke($model, $prepared->messages, $prepared->options);
            $answer = PlatformAnswer::ofResult($deferred->getResult(), $deferred->getMetadata(), $model);
        } catch (\Throwable $error) {
            $answer = $this->stoppedAnswer($error, $model, '');

            if (null === $answer) {
                throw $this->failed($error, $request, $model, $prepared->prompt, false);
            }
        }

        return $this->answered($request, $usage, $answer, $prepared->prompt);
    }

    public function stream(GatewayRequest $request): iterable
    {
        [$usage, $model] = $this->resolve($request);
        $prepared = PlatformRequest::of($request, true, $this->configuration->effort);
        $text = '';
        $answer = null;

        try {
            $deferred = $this->platform->invoke($model, $prepared->messages, $prepared->options);
            $result = $deferred->getResult();

            if ($result instanceof StreamResult) {
                foreach ($deferred->asStream() as $delta) {
                    if ($delta instanceof TextDelta) {
                        if ('' !== $delta->getText()) {
                            $text .= $delta->getText();

                            yield new StreamText($delta->getText());
                        }
                    } elseif (!$delta instanceof TokenUsageInterface && !$delta instanceof MetadataDelta) {
                        // A tool call, a thought, a search: something came that is not text, the stream is alive.
                        yield new StreamProgress();
                    }
                }

                $answer = PlatformAnswer::ofMessage($result->getAssistantMessage(), $deferred->getMetadata(), $model);
            } else {
                // A platform that answered a streamed call in one piece: its text is the only text of the stream.
                $answer = PlatformAnswer::ofResult($result, $deferred->getMetadata(), $model);

                if ('' !== $answer->text) {
                    $text = $answer->text;

                    yield new StreamText($answer->text);
                }
            }
        } catch (\Throwable $error) {
            $answer = $this->stoppedAnswer($error, $model, $text);

            if (null === $answer) {
                throw $this->failed($error, $request, $model, $prepared->prompt, '' !== $text);
            }
        }

        yield new StreamEnd($this->answered($request, $usage, $answer, $prepared->prompt));
    }

    /**
     * The usage and the model it runs on. A call that cannot start is logged as failed and refused.
     *
     * @return array{GeneratorUsage, string}
     */
    private function resolve(GatewayRequest $request): array
    {
        try {
            $usage = GeneratorUsages::get($request->usage);
        } catch (\InvalidArgumentException $error) {
            throw GatewayRefusal::unknownUsage($this->logFailure($request, null, PlatformRequest::of($request, false, $this->configuration->effort)->prompt), $error);
        }

        $model = $this->configuration->modelFor($usage);

        if (null === $model) {
            throw GatewayRefusal::usageOff($this->logFailure($request, null, PlatformRequest::of($request, false, $this->configuration->effort)->prompt), new \DomainException(\sprintf('No model is configured for the usage %s, nor for its %s range.', $usage->id, AiConfiguration::rangeOf($usage->tier))));
        }

        return [$usage, $model];
    }

    private function stoppedAnswer(\Throwable $error, string $model, string $text): ?PlatformAnswer
    {
        $finish = PlatformFailures::endOf($error);

        return null === $finish ? null : PlatformAnswer::stoppedAs($finish, $text, $model);
    }

    private function answered(GatewayRequest $request, GeneratorUsage $usage, PlatformAnswer $answer, string $prompt): GatewayResponse
    {
        $logId = $this->log->record(new AiUsageEntry(
            $request->usage,
            $answer->model,
            $request->correlationId,
            $answer->inputTokens,
            $answer->outputTokens,
            $answer->cacheReadTokens,
            $answer->cacheWriteTokens,
            $answer->finish->name,
            AiUsageEntry::DONE,
            $prompt,
            $request->systemActor,
        ));

        return new GatewayResponse(
            $answer->text,
            $answer->model,
            $answer->finish,
            $answer->inputTokens,
            $answer->outputTokens,
            $answer->cacheReadTokens,
            $answer->cacheWriteTokens,
            null,
            $logId,
            $usage->generative ? $this->markOf($usage, $answer->model, $logId) : null,
            $answer->toolCalls,
            $answer->message,
        );
    }

    private function markOf(GeneratorUsage $usage, string $model, int $logId): Provenance
    {
        return Provenance::fromStored([
            'ai_generated' => true,
            'usage' => $usage->id,
            'model' => $model,
            'generated_at' => Clock::get()->now()->format(\DATE_ATOM),
            'log_id' => $logId,
        ]);
    }

    /**
     * The refusal for an error of the platform, after its call was logged; the error itself when it is not the AI layer's.
     */
    private function failed(\Throwable $error, GatewayRequest $request, string $model, string $prompt, bool $afterText): \Throwable
    {
        $logId = $this->logFailure($request, $model, $prompt);

        return PlatformFailures::refusalOf($error, $logId, $afterText) ?? $error;
    }

    private function logFailure(GatewayRequest $request, ?string $model, string $prompt): int
    {
        return $this->log->record(new AiUsageEntry($request->usage, $model, $request->correlationId, 0, 0, 0, 0, null, AiUsageEntry::FAILED, $prompt, $request->systemActor));
    }
}
