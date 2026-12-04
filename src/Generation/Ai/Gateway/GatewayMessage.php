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
 * One message of a conversation.
 */
final readonly class GatewayMessage
{
    private function __construct(
        public MessageRole $role,
        public string $content,
        public ?string $callId = null,
        public ?GatewayResponse $answered = null,
    ) {
    }

    public static function user(string $content): self
    {
        return new self(MessageRole::User, $content);
    }

    public static function assistant(string $content): self
    {
        return new self(MessageRole::Assistant, $content);
    }

    /**
     * What a tool answered to the call with this id.
     */
    public static function toolResult(string $callId, string $content): self
    {
        return new self(MessageRole::Tool, $content, $callId);
    }

    /**
     * A response sent back as it came, with its tool calls and what the host that gave it needs to recognise it.
     */
    public static function answer(GatewayResponse $response): self
    {
        return new self(MessageRole::Assistant, $response->text, null, $response);
    }
}
