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
 * What a gateway raises when the call is refused or fails. The message is neutral, in English, and never the text of
 * the provider; the exception of the host, when there is one, is its `previous`.
 */
final class GatewayRefusal extends \RuntimeException
{
    private function __construct(
        string $message,
        public readonly RefusalKind $kind,
        public readonly ?int $logId = null,
        public readonly bool $retryable = false,
        public readonly ?string $guardrail = null,
        public readonly ?string $guardrailReason = null,
        ?\Throwable $previous = null,
        public readonly bool $withoutItsEnd = false,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function budget(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The budget of the AI is spent.', RefusalKind::Budget, $logId, previous: $previous);
    }

    public static function rateLimit(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('Too many requests were sent to the AI.', RefusalKind::RateLimit, $logId, previous: $previous);
    }

    public static function jurisdiction(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The provider is outside the jurisdiction the site accepts.', RefusalKind::Jurisdiction, $logId, previous: $previous);
    }

    public static function usageOff(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The usage is turned off or has no model.', RefusalKind::UsageOff, $logId, previous: $previous);
    }

    public static function keyUnreadable(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The key of the AI connection cannot be read.', RefusalKind::KeyUnreadable, $logId, previous: $previous);
    }

    public static function providerDown(bool $retryable, ?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The AI provider does not answer.', RefusalKind::ProviderDown, $logId, $retryable, previous: $previous);
    }

    /**
     * A stream that closed without its end: a provider down that may be tried again, with nothing of a provider in it.
     * `$withoutItsEnd` tells it from a failure the provider reported.
     */
    public static function endedWithoutItsEnd(?\Throwable $previous = null, ?int $logId = null): self
    {
        return new self('The AI provider does not answer.', RefusalKind::ProviderDown, $logId, true, previous: $previous, withoutItsEnd: true);
    }

    public static function unknownUsage(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The usage is not declared.', RefusalKind::UnknownUsage, $logId, previous: $previous);
    }

    public static function blockedByGuardrail(string $guardrail, ?string $reason, ?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('A guardrail stopped the request.', RefusalKind::BlockedByGuardrail, $logId, false, $guardrail, $reason, $previous);
    }

    public static function failure(?int $logId = null, ?\Throwable $previous = null): self
    {
        return new self('The AI call failed.', RefusalKind::Failure, $logId, previous: $previous);
    }
}
