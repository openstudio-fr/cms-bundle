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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;
use Symfony\AI\Platform\FinishReason\FinishReason as PlatformFinishReason;
use Symfony\AI\Platform\FinishReason\FinishReasonCase;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Metadata\Metadata;
use Symfony\AI\Platform\Result\ObjectResult;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Result\ToolCall as PlatformToolCall;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;

/**
 * What the model answered, read out of the result of the platform: the text, the calls to tools, how it stopped, the four
 * counts of tokens, the model, and the assistant message that sends it back in a conversation.
 *
 * The tokens are what the bridge gives (`token_usage` in the metadata of the result): a bridge that gives none, or no
 * cache counts, leaves them at 0.
 */
final readonly class PlatformAnswer
{
    /**
     * @param list<ToolCall> $toolCalls
     */
    public function __construct(
        public string $text,
        public array $toolCalls,
        public FinishReason $finish,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheReadTokens,
        public int $cacheWriteTokens,
        public string $model,
        public AssistantMessage $message,
    ) {
    }

    /**
     * From the result of a call that was not streamed.
     */
    public static function ofResult(ResultInterface $result, Metadata $metadata, string $requestedModel): self
    {
        $message = $result instanceof ObjectResult
            ? Message::ofAssistant(json_encode($result->getContent(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE))
            : Message::ofAssistant($result);

        return self::ofMessage($message, $metadata, $requestedModel);
    }

    /**
     * From the assistant message the platform put together out of a stream.
     */
    public static function ofMessage(AssistantMessage $message, Metadata $metadata, string $requestedModel): self
    {
        $toolCalls = array_map(
            static fn (PlatformToolCall $call): ToolCall => new ToolCall($call->getId(), $call->getName(), $call->getArguments()),
            $message->getToolCalls(),
        );
        $usage = $metadata->get('token_usage');
        $usage = $usage instanceof TokenUsageInterface ? $usage : null;
        $finish = $metadata->get('finish_reason');

        return new self(
            $message->asText() ?? '',
            $toolCalls,
            self::finishOf($finish instanceof PlatformFinishReason ? $finish : null, [] !== $toolCalls),
            $usage?->getPromptTokens() ?? 0,
            $usage?->getCompletionTokens() ?? 0,
            $usage?->getCacheReadTokens() ?? 0,
            $usage?->getCacheCreationTokens() ?? 0,
            $usage?->getModel() ?? $requestedModel,
            $message,
        );
    }

    /**
     * An answer cut short with no text of its own to give: the model stopped on the cap or on its filter, and the bridge
     * raised instead of giving a result.
     */
    public static function stoppedAs(FinishReason $finish, string $text, string $requestedModel): self
    {
        return new self($text, [], $finish, 0, 0, 0, 0, $requestedModel, '' === $text ? Message::ofAssistant() : Message::ofAssistant($text));
    }

    /**
     * How the platform says the model stopped, as the port says it. A bridge that says nothing leaves `Other`, unless the
     * answer holds calls to tools: then it stopped on them.
     */
    public static function finishOf(?PlatformFinishReason $reason, bool $hasToolCalls): FinishReason
    {
        if (null === $reason) {
            return $hasToolCalls ? FinishReason::ToolCalls : FinishReason::Other;
        }

        return match ($reason->getCase()) {
            FinishReasonCase::STOP, FinishReasonCase::STOP_SEQUENCE => FinishReason::Completed,
            FinishReasonCase::LENGTH => FinishReason::MaxTokens,
            FinishReasonCase::TOOL_CALL => FinishReason::ToolCalls,
            FinishReasonCase::CONTENT_FILTER => FinishReason::ContentFilter,
            FinishReasonCase::OTHER => FinishReason::Other,
        };
    }
}
