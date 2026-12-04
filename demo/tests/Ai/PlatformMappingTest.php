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

namespace App\Tests\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\OutputSchema;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformAnswer;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformFailures;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Bridge\Anthropic\Claude;
use Symfony\AI\Platform\Bridge\Anthropic\ModelClient;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\BadRequestException;
use Symfony\AI\Platform\Exception\ContentFilterException;
use Symfony\AI\Platform\Exception\ExceedContextSizeException;
use Symfony\AI\Platform\Exception\IncompleteStreamException;
use Symfony\AI\Platform\Exception\MaxOutputTokensException;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Exception\ServerException;
use Symfony\AI\Platform\FinishReason\FinishReason as PlatformFinishReason;
use Symfony\AI\Platform\FinishReason\FinishReasonCase;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\Exception\ServerException as HttpServerException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What the errors of `symfony/ai-platform` and the ends of its results are to the port.
 */
final class PlatformMappingTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable, RefusalKind, bool}>
     */
    public static function refusals(): iterable
    {
        yield 'authentication' => [new AuthenticationException('x'), RefusalKind::KeyUnreadable, false];
        yield 'rate limit' => [new RateLimitExceededException(30, 'x'), RefusalKind::RateLimit, false];
        yield 'server error' => [new ServerException(529, 'x'), RefusalKind::ProviderDown, true];
        yield 'stream stopped before its end' => [new IncompleteStreamException('x'), RefusalKind::ProviderDown, true];
        yield 'network' => [new TransportException('x'), RefusalKind::ProviderDown, true];
        yield 'http 401' => [new ClientException(new MockResponse('', ['http_code' => 401])), RefusalKind::KeyUnreadable, false];
        yield 'http 403' => [new ClientException(new MockResponse('', ['http_code' => 403])), RefusalKind::KeyUnreadable, false];
        yield 'http 429' => [new ClientException(new MockResponse('', ['http_code' => 429])), RefusalKind::RateLimit, false];
        yield 'http 502' => [new HttpServerException(new MockResponse('', ['http_code' => 502])), RefusalKind::ProviderDown, true];
        yield 'http 400' => [new ClientException(new MockResponse('', ['http_code' => 400])), RefusalKind::Failure, false];
        yield 'bad request' => [new BadRequestException('x'), RefusalKind::Failure, false];
        yield 'context too large' => [new ExceedContextSizeException('x'), RefusalKind::Failure, false];
        yield 'model not found' => [new ModelNotFoundException('x'), RefusalKind::Failure, false];
        yield 'any other error of the package' => [new RuntimeException('x'), RefusalKind::Failure, false];
    }

    #[DataProvider('refusals')]
    public function testAnErrorOfThePackageIsARefusalOfItsKindThatKeepsTheError(\Throwable $error, RefusalKind $kind, bool $retryable): void
    {
        $refusal = PlatformFailures::refusalOf($error, 12);

        self::assertNotNull($refusal);
        self::assertSame($kind, $refusal->kind);
        self::assertSame($retryable, $refusal->retryable);
        self::assertSame(12, $refusal->logId);
        self::assertSame($error, $refusal->getPrevious());
        self::assertStringNotContainsString($error->getMessage(), $refusal->getMessage(), 'The message is the port\'s, never the text of the error of the provider.');
    }

    public function testAnErrorOfThePackageAfterAFirstTextOfAStreamIsACutStream(): void
    {
        $refusal = PlatformFailures::refusalOf(new RuntimeException('x'), 3, true);

        self::assertNotNull($refusal);
        self::assertSame(RefusalKind::ProviderDown, $refusal->kind);
        self::assertTrue($refusal->retryable);
        self::assertSame(RefusalKind::KeyUnreadable, PlatformFailures::refusalOf(new AuthenticationException('x'), 3, true)?->kind, 'A refused key stays refused.');
    }

    public function testAnotherExceptionIsNotARefusal(): void
    {
        self::assertNull(PlatformFailures::refusalOf(new \LogicException('not the AI layer'), null));
        self::assertNull(PlatformFailures::refusalOf(new \RuntimeException('nor this'), null));
    }

    public function testTheCapAndTheFilterAreEndsAndNothingElseIs(): void
    {
        self::assertSame(FinishReason::MaxTokens, PlatformFailures::endOf(new MaxOutputTokensException('x')));
        self::assertSame(FinishReason::ContentFilter, PlatformFailures::endOf(new ContentFilterException('x')));
        self::assertNull(PlatformFailures::endOf(new RuntimeException('x')));
        self::assertNull(PlatformFailures::endOf(new ServerException(500)));
    }

    /**
     * @return iterable<string, array{?FinishReasonCase, bool, FinishReason}>
     */
    public static function finishes(): iterable
    {
        yield 'stop' => [FinishReasonCase::STOP, false, FinishReason::Completed];
        yield 'stop sequence' => [FinishReasonCase::STOP_SEQUENCE, false, FinishReason::Completed];
        yield 'length' => [FinishReasonCase::LENGTH, false, FinishReason::MaxTokens];
        yield 'tool call' => [FinishReasonCase::TOOL_CALL, true, FinishReason::ToolCalls];
        yield 'content filter' => [FinishReasonCase::CONTENT_FILTER, false, FinishReason::ContentFilter];
        yield 'other' => [FinishReasonCase::OTHER, false, FinishReason::Other];
        yield 'none said, no call' => [null, false, FinishReason::Other];
        yield 'none said, calls' => [null, true, FinishReason::ToolCalls];
    }

    #[DataProvider('finishes')]
    public function testTheEndOfTheModelIsTheOneOfThePort(?FinishReasonCase $case, bool $hasToolCalls, FinishReason $expected): void
    {
        self::assertSame($expected, PlatformAnswer::finishOf(null === $case ? null : new PlatformFinishReason($case, 'raw'), $hasToolCalls));
    }

    public function testTheEffortIsDroppedWhenTheHostSaysNone(): void
    {
        $request = new GatewayRequest(GeneratorUsages::TEXT, [GatewayMessage::user('x')], effort: 'high');

        self::assertArrayNotHasKey('output_config', PlatformRequest::of($request, false)->options);
        self::assertArrayNotHasKey('output_config', PlatformRequest::of($request, false, AiConfiguration::EFFORT_NONE)->options);
    }

    public function testTheEffortIsTheOptionOutputConfigEffortWhenTheHostSaysAnthropicAndNothingWhenTheRequestHasNone(): void
    {
        $with = new GatewayRequest(GeneratorUsages::TEXT, [GatewayMessage::user('x')], effort: 'high');
        $without = new GatewayRequest(GeneratorUsages::TEXT, [GatewayMessage::user('x')]);

        self::assertSame(['effort' => 'high'], PlatformRequest::of($with, false, AiConfiguration::EFFORT_ANTHROPIC)->options['output_config']);
        self::assertArrayNotHasKey('output_config', PlatformRequest::of($without, false, AiConfiguration::EFFORT_ANTHROPIC)->options);
    }

    public function testTheBodyTheAnthropicBridgeSendsKeepsTheEffortAndTheFormatOfTheSchemaTogether(): void
    {
        $request = new GatewayRequest(
            GeneratorUsages::TEXT,
            [GatewayMessage::user('x')],
            effort: 'high',
            schema: new OutputSchema('text', ['type' => 'object', 'properties' => ['text' => ['type' => 'string']]]),
        );
        $options = PlatformRequest::of($request, false, AiConfiguration::EFFORT_ANTHROPIC)->options;
        self::assertSame(['effort' => 'high'], $options['output_config'], 'What the adapter hands over.');
        self::assertSame(
            ['type' => 'json_schema', 'json_schema' => ['name' => 'text', 'schema' => ['type' => 'object', 'properties' => ['text' => ['type' => 'string']]]]],
            $options['response_format'],
            'The schema of the answer is handed over whole.',
        );

        $body = null;
        $client = new ModelClient(new MockHttpClient(static function (string $method, string $url, array $sent) use (&$body): MockResponse {
            $body = json_decode((string) $sent['body'], true, flags: \JSON_THROW_ON_ERROR);

            return new MockResponse('{}');
        }), 'key');
        $client->request(new Claude('claude-sonnet-4-5'), ['messages' => [['role' => 'user', 'content' => 'x']]], $options)->getObject()->getStatusCode();

        self::assertIsArray($body);
        self::assertSame('high', $body['output_config']['effort'] ?? null, 'The effort reaches the body.');
        self::assertSame('json_schema', $body['output_config']['format']['type'] ?? null, 'The format of the schema is beside it, not instead of it.');
        self::assertArrayNotHasKey('response_format', $body);
    }
}
