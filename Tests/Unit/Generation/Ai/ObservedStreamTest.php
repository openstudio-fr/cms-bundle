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

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamProgress;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;
use OpenStudio\CmsBundle\Generation\Ai\ObservedStream;
use OpenStudio\CmsBundle\Generation\Ai\StreamCutException;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationObserverInterface;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;

/**
 * The text of a stream, told to the observer of the screen as a count of characters.
 */
final class ObservedStreamTest extends TestCase
{
    public function testTheObserverIsToldTheCharactersWrittenSoFar(): void
    {
        $observer = new RecordingObserver();
        $response = ScriptedGateway::response('Bonjour le monde');
        $gateway = (new ScriptedGateway())->streamed(['Bonjour', ' le', ' monde'], $response);

        $read = (new ObservedStream())->read($gateway->stream(self::anyRequest()), $observer);

        self::assertSame([7, 10, 16], $observer->characters);
        self::assertSame($response, $read);
    }

    public function testCharactersAreCountedNotBytes(): void
    {
        $observer = new RecordingObserver();
        $gateway = (new ScriptedGateway())->streamed(['é', 'à€'], ScriptedGateway::response('éà€'));

        (new ObservedStream())->read($gateway->stream(self::anyRequest()), $observer);

        self::assertSame([1, 3], $observer->characters);
    }

    public function testAStreamIsReadWithoutObserver(): void
    {
        $response = ScriptedGateway::response('Texte');
        $gateway = (new ScriptedGateway())->streamed(['Texte'], $response);

        self::assertSame($response, (new ObservedStream())->read($gateway->stream(self::anyRequest())));
    }

    public function testToolCallsAreInTheResponseAndTellTheObserverNothing(): void
    {
        $observer = new RecordingObserver();
        $response = ScriptedGateway::response('', null, [new ToolCall('call_1', 'search_pages', ['query' => 'tarte'])]);
        $gateway = (new ScriptedGateway())->streamed([], $response);

        $read = (new ObservedStream())->read($gateway->stream(self::anyRequest()), $observer);

        self::assertSame([], $observer->characters);
        self::assertSame('search_pages', $read->toolCalls[0]->name);
    }

    public function testAnEventOfAKindToComeIsIgnored(): void
    {
        $observer = new RecordingObserver();
        $response = ScriptedGateway::response('ab');
        $events = [
            new class {
            },
            new StreamText('ab'),
            new StreamEnd($response),
        ];

        $read = (new ObservedStream())->read($events, $observer);

        self::assertSame([2], $observer->characters);
        self::assertSame($response, $read);
    }

    public function testAStreamCutBeforeItsLastEventIsAnError(): void
    {
        $this->expectException(GenerationException::class);
        $this->expectExceptionMessage('The AI gateway closed the stream before answering.');

        (new ObservedStream())->read([new StreamText('abc')]);
    }

    public function testAFailureAfterNothingButProgressIsACutThatMayBeAskedAgain(): void
    {
        $observer = new RecordingObserver();
        $gateway = (new ScriptedGateway())->streamOf([new StreamProgress()]);

        try {
            (new ObservedStream())->read($gateway->stream(self::anyRequest()), $observer);
            self::fail('A stream with no end must raise.');
        } catch (StreamCutException $cut) {
            self::assertSame('The AI gateway closed the stream before answering.', $cut->getMessage());
            self::assertSame([], $observer->characters, 'A progress is no character.');
        }

        $failing = (new ScriptedGateway())->cutAfter([], GatewayRefusal::providerDown(true, 5, new \RuntimeException('x')));
        $this->expectException(StreamCutException::class);
        (new ObservedStream())->read($this->withProgress($failing->stream(self::anyRequest())));
    }

    public function testAStreamOfToolCallsAloneCutHalfWayCountsAsReceived(): void
    {
        $observer = new RecordingObserver();
        $gateway = (new ScriptedGateway())->cutAfter([], GatewayRefusal::providerDown(true, 5, new \RuntimeException('x')), [new ToolCall('toolu_1', 'search_pages', ['query' => 'tarif'])]);

        try {
            (new ObservedStream())->read($gateway->stream(self::anyRequest()), $observer);
            self::fail('A stream cut after a call received must raise.');
        } catch (StreamCutException $cut) {
            self::assertSame([], $observer->characters, 'A call received is no character.');
        }
    }

    public function testAFailureBeforeAnyEventIsNotACut(): void
    {
        $gateway = (new ScriptedGateway())->cutAfter([], GatewayRefusal::providerDown(true, 5, new \RuntimeException('x')));

        $this->expectException(GatewayRefusal::class);

        (new ObservedStream())->read($gateway->stream(self::anyRequest()));
    }

    /**
     * @param iterable<object> $events
     *
     * @return \Generator<object>
     */
    private function withProgress(iterable $events): \Generator
    {
        yield new StreamProgress();

        yield from $events;
    }

    private static function anyRequest(): GatewayRequest
    {
        return new GatewayRequest('theliacms.test', [GatewayMessage::user('Hello')]);
    }
}

final class RecordingObserver implements GenerationObserverInterface
{
    /** @var list<int> */
    public array $characters = [];

    public function onTurn(int $turn, array $tools): void
    {
    }

    public function onText(int $characters): void
    {
        $this->characters[] = $characters;
    }

    public function onCorrection(int $round, array $problems): void
    {
    }

    public function onCut(): void
    {
    }
}
