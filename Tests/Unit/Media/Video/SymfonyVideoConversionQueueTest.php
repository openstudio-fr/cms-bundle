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

namespace OpenStudio\CmsBundle\Tests\Unit\Media\Video;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Media\Icon\IconCacheInvalidator;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Video\FfmpegBinary;
use OpenStudio\CmsBundle\Media\Video\RunVideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConverter;
use OpenStudio\CmsBundle\Media\Video\VideoFailure;
use OpenStudio\CmsBundle\Symfony\Media\RunVideoConversionHandler;
use OpenStudio\CmsBundle\Symfony\Media\SymfonyVideoConversionQueue;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use OpenStudio\CmsBundle\Tests\Contract\Media\VideoConversionQueueContract;
use OpenStudio\CmsBundle\Tests\Support\FakeProcessExecutor;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryMediaLibrary;
use OpenStudio\CmsBundle\Tests\Support\InMemoryMediaTags;

/**
 * The queue of a Symfony host, with a bus of Messenger and without one. The
 * rows are a spy that knows no conversion: the converter that is asked for an
 * id answers nothing and the id is what the spy keeps.
 */
final class SymfonyVideoConversionQueueTest extends TestCase
{
    use VideoConversionQueueContract;

    /** @var list<int> the conversions the converter was asked for */
    private array $asked = [];

    /** @var list<Envelope> */
    private array $dispatched = [];

    private ?SymfonyVideoConversionQueue $queue = null;

    private bool $withBus = false;

    protected function queue(): SymfonyVideoConversionQueue
    {
        return $this->queue ??= new SymfonyVideoConversionQueue($this->converter(), $this->withBus ? $this->bus() : null);
    }

    protected function waitingConversion(): int
    {
        static $next = 100;

        return ++$next;
    }

    protected function runWhatTheHostRuns(): void
    {
        if (!$this->withBus) {
            $this->queue()->runPending();

            return;
        }

        $handler = new RunVideoConversionHandler($this->converter());

        foreach ($this->dispatched as $envelope) {
            $message = $envelope->getMessage();
            self::assertInstanceOf(RunVideoConversion::class, $message);
            $handler($message);
        }
    }

    protected function isConverted(int $conversionId): bool
    {
        return \in_array($conversionId, $this->asked, true);
    }

    /** The contract, a second time, with a bus in the application. */
    public function testWithABusTheContractHoldsToo(): void
    {
        $this->withBus = true;
        $this->queue = null;

        $this->testNothingIsConvertedBeforeTheHostRunsIt();
        $this->testAPushedConversionIsConvertedWhenTheHostRunsIt();
        $this->testEveryPushedConversionIsConvertedAndOnlyThose();
    }

    public function testWithABusAPushIsOneMessageWithNoStampAndTheQueueConvertsNothing(): void
    {
        $this->withBus = true;

        $this->queue()->push(7);
        $this->queue()->runPending();

        self::assertCount(1, $this->dispatched);
        self::assertEquals(new RunVideoConversion(7), $this->dispatched[0]->getMessage());
        self::assertSame([], $this->dispatched[0]->all(), 'No transport stamp: the application routes the message, or Messenger handles it at once.');
        self::assertSame([], $this->asked, 'The bus and its handler convert, not the queue, not at terminate.');
    }

    public function testWithoutABusNothingIsDispatchedAndAConversionRunsOnceWhateverTheNumberOfTerminates(): void
    {
        $this->queue()->push(9);
        $this->queue()->runPending();
        $this->queue()->runPending();

        self::assertSame([9], $this->asked);
        self::assertSame([], $this->dispatched);
    }

    public function testTheRunIsBoundToTheEndOfTheResponseAndToTheEndOfACommand(): void
    {
        $listeners = [];

        foreach ((new \ReflectionMethod(SymfonyVideoConversionQueue::class, 'runPending'))->getAttributes(AsEventListener::class) as $attribute) {
            $listeners[] = $attribute->newInstance()->event;
        }

        sort($listeners);
        $expected = [ConsoleEvents::TERMINATE, KernelEvents::TERMINATE];
        sort($expected);

        self::assertSame($expected, $listeners);
    }

    private function bus(): MessageBusInterface
    {
        return new class($this->dispatched) implements MessageBusInterface {
            /** @param list<Envelope> $dispatched */
            public function __construct(public array &$dispatched)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                return $this->dispatched[] = Envelope::wrap($message, $stamps);
            }
        };
    }

    private function converter(): VideoConverter
    {
        $asked = &$this->asked;
        $rows = new class($asked) implements VideoConversionRows {
            /** @param list<int> $asked */
            public function __construct(public array &$asked)
            {
            }

            public function queue(int $videoId): int
            {
                return $videoId;
            }

            public function find(int $conversionId): ?VideoConversion
            {
                $this->asked[] = $conversionId;

                return null;
            }

            public function ofVideos(array $videoIds): array
            {
                return [];
            }

            public function finish(int $conversionId, ?int $posterId): void
            {
            }

            public function fail(int $conversionId, VideoFailure $failure, ?string $detail): void
            {
            }

            public function forgetVideo(int $videoId): void
            {
            }
        };
        $executor = new FakeProcessExecutor();
        $languages = new InMemoryLanguages([new Language('en_US', 'en', 'English')]);
        $tags = new InMemoryMediaTags();
        $media = new InMemoryMediaLibrary($tags);
        $iconRows = new class implements IconNameRows {
            public function all(): array
            {
                return [];
            }

            public function nameOf(int $imageId): ?string
            {
                return null;
            }

            public function holderOf(string $name): ?int
            {
                return null;
            }

            public function name(int $imageId, string $name): void
            {
            }

            public function removeName(string $name): void
            {
            }

            public function removeImage(int $imageId): void
            {
            }
        };

        return new VideoConverter(
            $languages,
            new FfmpegBinary($executor),
            $executor,
            $media,
            new CmsMediaLibrary($languages, new RequestStack(), $media, $tags, new IconNames(new IconCacheInvalidator(null), $media, $iconRows)),
            $rows,
        );
    }
}
