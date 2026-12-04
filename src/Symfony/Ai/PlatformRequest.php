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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\MessageRole;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolDefinition;
use Symfony\AI\Platform\Message\AssistantMessage;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;
use Symfony\AI\Platform\PlatformOptions;
use Symfony\AI\Platform\Result\ToolCall as PlatformToolCall;
use Symfony\AI\Platform\Tool\ExecutionReference;
use Symfony\AI\Platform\Tool\Tool;

/**
 * A request of the port as the platform takes it: the messages (the system text, then the untrusted texts, each a message of
 * its own, then the conversation) and the options (the output cap, the tools, the JSON format of the answer, the stream).
 *
 * The effort is handed over as the host says (`AiConfiguration::$effort`): `anthropic` puts it in the option
 * `output_config.effort`, which the bridge of Anthropic of `symfony/ai-anthropic-platform` 0.15 sends to the API and next to
 * which it adds `output_config.format` when the request has a schema; `none` drops it. The system actor is not sent, a
 * provider has no use for it: the usage log keeps it.
 */
final readonly class PlatformRequest
{
    /**
     * @param array<string, mixed> $options
     */
    private function __construct(
        public MessageBag $messages,
        public array $options,
        public string $prompt,
    ) {
    }

    public static function of(GatewayRequest $request, bool $stream, string $effort = AiConfiguration::EFFORT_NONE): self
    {
        $bag = new MessageBag();

        if (null !== $request->system) {
            $bag->add(Message::forSystem($request->system));
        }

        $token = UntrustedEnvelope::tokenFor($request->untrusted);

        foreach ($request->untrusted as $text) {
            $message = Message::ofUser(UntrustedEnvelope::wrap($text, $token));
            $message->getMetadata()->add(UntrustedEnvelope::MESSAGE_MARK, true);
            $bag->add($message);
        }

        $calls = [];

        foreach ($request->messages as $message) {
            $bag->add(self::messageOf($message, $calls));
        }

        $options = [];

        if (null !== $request->maxOutputTokens) {
            $options[PlatformOptions::MAX_OUTPUT_TOKENS] = $request->maxOutputTokens;
        }

        if ([] !== $request->tools) {
            $options['tools'] = array_map(
                static fn (ToolDefinition $tool): Tool => new Tool(new ExecutionReference(PlatformGateway::class), $tool->name, $tool->description, [] === $tool->inputSchema ? null : $tool->inputSchema),
                $request->tools,
            );
        }

        if (null !== $request->schema) {
            $options['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => $request->schema->name, 'schema' => $request->schema->jsonSchema],
            ];
        }

        if (null !== $request->effort && AiConfiguration::EFFORT_ANTHROPIC === $effort) {
            $options['output_config'] = ['effort' => $request->effort];
        }

        if ($stream) {
            $options['stream'] = true;
        }

        return new self($bag, $options, self::promptOf($request));
    }

    /**
     * What was sent, as the log keeps it: the system text, the messages and the untrusted texts as they were given.
     */
    private static function promptOf(GatewayRequest $request): string
    {
        return json_encode([
            'system' => $request->system,
            'messages' => array_map(static fn (GatewayMessage $message): array => [
                'role' => strtolower($message->role->name),
                'content' => $message->content,
                'call_id' => $message->callId,
                'tool_calls' => array_map(static fn ($call): array => ['id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments], null === $message->answered ? [] : $message->answered->toolCalls),
            ], $request->messages),
            'untrusted' => array_map(static fn ($text): array => ['source' => $text->source->name, 'reference' => $text->reference, 'content' => $text->content], $request->untrusted),
        ], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
    }

    /**
     * @param array<string, PlatformToolCall> $calls the calls of the answers seen so far, by id, to name the tool a result answers
     */
    private static function messageOf(GatewayMessage $message, array &$calls): MessageInterface
    {
        if (MessageRole::User === $message->role) {
            return Message::ofUser($message->content);
        }

        if (MessageRole::Tool === $message->role) {
            $id = (string) $message->callId;

            return Message::ofToolCall($calls[$id] ?? new PlatformToolCall($id, 'tool'), $message->content);
        }

        $assistant = null === $message->answered ? Message::ofAssistant($message->content) : self::answerOf($message->answered);

        foreach ($assistant->getToolCalls() as $call) {
            $calls[$call->getId()] = $call;
        }

        return $assistant;
    }

    private static function answerOf(GatewayResponse $answer): AssistantMessage
    {
        if ($answer->hostState instanceof AssistantMessage) {
            return $answer->hostState;
        }

        $parts = '' === $answer->text ? [] : [$answer->text];
        $calls = array_map(static fn ($call): PlatformToolCall => new PlatformToolCall($call->id, $call->name, $call->arguments), $answer->toolCalls);

        return Message::ofAssistant(...$parts, ...$calls);
    }
}
