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

namespace OpenStudio\CmsBundle\Tests\Unit\Theme\Place;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * The service that writes a place: the writers that write it, in the order they are given, the fragments
 * concatenated; a writer that throws is logged and skipped, and rethrown in debug.
 */
final class PlaceWritersTest extends TestCase
{
    public function testTheFragmentsOfTheWritersOfAPlaceAreConcatenatedInTheirOrder(): void
    {
        $first = $this->writer(['head'], 'A');
        $second = $this->writer(['head', 'foot'], 'B');
        $third = $this->writer(['head'], 'C');

        self::assertSame('ABC', (new PlaceWriters(false, new RecordingLogger(), [$first, $second, $third]))->write('head'));
        self::assertSame('CBA', (new PlaceWriters(false, new RecordingLogger(), [$third, $second, $first]))->write('head'));
    }

    public function testAWriterThatDoesNotWriteThePlaceIsNotAsked(): void
    {
        $foot = $this->writer(['foot'], 'FOOT');

        self::assertSame('B', (new PlaceWriters(false, new RecordingLogger(), [$foot, $this->writer(['head'], 'B')]))->write('head'));
        self::assertSame(0, $foot->asked, 'write() is never called for a place the writer does not write.');
    }

    public function testAPlaceNoWriterWritesIsEmptyAndNotWritten(): void
    {
        $places = new PlaceWriters(false, new RecordingLogger(), [$this->writer(['head'], 'A')]);

        self::assertSame('', $places->write('nowhere'));
        self::assertFalse($places->writes('nowhere'));
        self::assertTrue($places->writes('head'));
    }

    public function testTheParametersOfThePlaceReachTheWriter(): void
    {
        $writer = $this->writer(['product.content'], 'X');
        (new PlaceWriters(false, new RecordingLogger(), [$writer]))->write('product.content', ['product' => ['id' => 4]]);

        self::assertSame(['product' => ['id' => 4]], $writer->parameters);
    }

    public function testAWriterThatThrowsIsLoggedAndSkippedWhenDebugIsOff(): void
    {
        $logger = new RecordingLogger();
        $failing = $this->writer(['head'], 'never', new \RuntimeException('boom'));

        $written = (new PlaceWriters(false, $logger, [$this->writer(['head'], 'A'), $failing, $this->writer(['head'], 'C')]))->write('head');

        self::assertSame('AC', $written);
        self::assertCount(1, $logger->records);
        self::assertSame('error', $logger->records[0]['level']);
        self::assertSame('head', $logger->records[0]['place']);
        self::assertSame('boom', $logger->records[0]['message']);
        self::assertSame($failing::class, $logger->records[0]['writer']);
    }

    public function testTheExceptionOfAWriterGoesUpInDebug(): void
    {
        $this->expectExceptionMessage('boom');

        (new PlaceWriters(true, new RecordingLogger(), [$this->writer(['head'], 'A'), $this->writer(['head'], 'B', new \RuntimeException('boom'))]))->write('head');
    }

    /**
     * @param list<string> $places
     */
    private function writer(array $places, string $fragment, ?\Throwable $failure = null): ScriptedWriter
    {
        return new ScriptedWriter($places, $fragment, $failure);
    }
}

final class ScriptedWriter implements PlaceWriter
{
    public int $asked = 0;

    /** @var array<string, mixed> */
    public array $parameters = [];

    /**
     * @param list<string> $places
     */
    public function __construct(private readonly array $places, private readonly string $fragment, private readonly ?\Throwable $failure)
    {
    }

    public function writes(string $place): bool
    {
        return \in_array($place, $this->places, true);
    }

    public function write(string $place, array $parameters): string
    {
        ++$this->asked;
        $this->parameters = $parameters;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return $this->fragment;
    }
}

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array<string, mixed>> */
    public array $records = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => $context['message'] ?? '', 'place' => $context['place'] ?? '', 'writer' => $context['writer'] ?? ''];
    }
}
