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

namespace App\Tests\Media;

use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Symfony\Media\RunVideoConversionHandler;
use OpenStudio\CmsBundle\Symfony\Media\SymfonyVideoConversionQueue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;
use OpenStudio\CmsBundle\Tests\Contract\Media\VideoConversionQueueContract;

/**
 * The queue of the conversions on the demonstration host, which has no
 * Messenger: the ids are kept and converted when the response is sent or the
 * command has ended, through the events of the container. A conversion whose
 * video is not in the library ends by forgetting its row, ffmpeg or not.
 */
final class SymfonyVideoConversionQueueTest extends KernelTestCase
{
    use VideoConversionQueueContract;

    private string $event = KernelEvents::TERMINATE;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function queue(): VideoConversionQueue
    {
        $queue = self::getContainer()->get('test.'.VideoConversionQueue::class);
        self::assertInstanceOf(SymfonyVideoConversionQueue::class, $queue);

        return $queue;
    }

    protected function waitingConversion(): int
    {
        return $this->rows()->queue(random_int(1000000, 1900000000));
    }

    protected function runWhatTheHostRuns(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        if (KernelEvents::TERMINATE === $this->event) {
            $dispatcher->dispatch(new TerminateEvent(self::$kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);

            return;
        }

        $dispatcher->dispatch(new ConsoleTerminateEvent(new Command('probe'), new ArrayInput([]), new NullOutput(), 0), ConsoleEvents::TERMINATE);
    }

    protected function isConverted(int $conversionId): bool
    {
        return null === $this->rows()->find($conversionId);
    }

    public function testTheContractHoldsWhenACommandEndsToo(): void
    {
        $this->event = ConsoleEvents::TERMINATE;

        $this->testAPushedConversionIsConvertedWhenTheHostRunsIt();
        $this->testEveryPushedConversionIsConvertedAndOnlyThose();
    }

    public function testTheHostHasNoBusAndTheMessageHandlerIsNotRegistered(): void
    {
        self::assertFalse(self::getContainer()->has(MessageBusInterface::class), 'The demonstration host has no Messenger: the branch of the queue without a bus is the one played here.');
        self::assertFalse(self::getContainer()->has(RunVideoConversionHandler::class));
    }

    private function rows(): VideoConversionRows
    {
        $rows = self::getContainer()->get('test.'.VideoConversionRows::class);
        self::assertInstanceOf(VideoConversionRows::class, $rows);

        return $rows;
    }
}
