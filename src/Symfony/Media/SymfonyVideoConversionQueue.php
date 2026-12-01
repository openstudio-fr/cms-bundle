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

namespace OpenStudio\CmsBundle\Symfony\Media;

use OpenStudio\CmsBundle\Media\Video\RunVideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConverter;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Where the conversions of a Symfony host wait. With Messenger in the
 * application, a `RunVideoConversion` message goes to its default bus, with no
 * transport stamp: the application routes it to a worker, or Messenger handles
 * it at once. Without Messenger the ids are kept and converted once the
 * response is sent (`kernel.terminate`), or once the command has ended
 * (`console.terminate`): the visitor of the screen does not wait for them.
 */
final class SymfonyVideoConversionQueue implements VideoConversionQueue
{
    /** @var list<int> the conversions to run when the response has gone, without Messenger */
    private array $pending = [];

    public function __construct(
        private readonly VideoConverter $converter,
        private readonly ?MessageBusInterface $bus = null,
    ) {
    }

    public function push(int $conversionId): void
    {
        if (null !== $this->bus) {
            $this->bus->dispatch(new RunVideoConversion($conversionId));

            return;
        }

        $this->pending[] = $conversionId;
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function runPending(): void
    {
        while (null !== ($conversionId = array_shift($this->pending))) {
            $this->converter->convert($conversionId);
        }
    }
}
