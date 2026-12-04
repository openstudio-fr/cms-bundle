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
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\ContentFilterException;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Exception\IncompleteStreamException;
use Symfony\AI\Platform\Exception\MaxOutputTokensException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Exception\ServerException;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * What the errors of `symfony/ai-platform` (and of its HTTP client) are to the port: a refusal of a kind, with no text of
 * the provider in its message and the error of the package as its `previous`, or, for a model stopped by its cap or its
 * filter, an end of the answer and no refusal at all.
 *
 *  - the key is refused (authentication, HTTP 401 and 403): `KeyUnreadable`;
 *  - the provider limits the rate (HTTP 429): `RateLimit`;
 *  - the provider is down, or the network (server error, transport): `ProviderDown`, to ask again;
 *  - a stream that stopped before its end: `ProviderDown` to ask again, marked `withoutItsEnd`;
 *  - the model stopped on its filter or on its cap: the end `ContentFilter` or `MaxTokens`, not a refusal;
 *  - any other error of the package: `Failure`; after a first text of a stream, `ProviderDown` (the stream was cut).
 *
 * An exception of another kind is not the AI layer's: `refusalOf()` answers null and it passes.
 */
final class PlatformFailures
{
    /**
     * @param int|null $logId     the line of the log that kept the failed call
     * @param bool     $afterText whether a stream had already given a text
     */
    public static function refusalOf(\Throwable $error, ?int $logId, bool $afterText = false): ?GatewayRefusal
    {
        if ($error instanceof AuthenticationException) {
            return GatewayRefusal::keyUnreadable($logId, $error);
        }

        if ($error instanceof RateLimitExceededException) {
            return GatewayRefusal::rateLimit($logId, $error);
        }

        if ($error instanceof IncompleteStreamException) {
            return GatewayRefusal::endedWithoutItsEnd($error, $logId);
        }

        if ($error instanceof ServerException || $error instanceof TransportExceptionInterface) {
            return GatewayRefusal::providerDown(true, $logId, $error);
        }

        if ($error instanceof HttpExceptionInterface) {
            $status = $error->getResponse()->getStatusCode();

            return match (true) {
                401 === $status, 403 === $status => GatewayRefusal::keyUnreadable($logId, $error),
                429 === $status => GatewayRefusal::rateLimit($logId, $error),
                $status >= 500 => GatewayRefusal::providerDown(true, $logId, $error),
                default => self::other($error, $logId, $afterText),
            };
        }

        if ($error instanceof ExceptionInterface) {
            return self::other($error, $logId, $afterText);
        }

        return null;
    }

    /**
     * How the model stopped, when the bridge raised for it instead of giving a result; null for any other error.
     */
    public static function endOf(\Throwable $error): ?FinishReason
    {
        return match (true) {
            $error instanceof MaxOutputTokensException => FinishReason::MaxTokens,
            $error instanceof ContentFilterException => FinishReason::ContentFilter,
            default => null,
        };
    }

    private static function other(\Throwable $error, ?int $logId, bool $afterText): GatewayRefusal
    {
        return $afterText ? GatewayRefusal::providerDown(true, $logId, $error) : GatewayRefusal::failure($logId, $error);
    }
}
