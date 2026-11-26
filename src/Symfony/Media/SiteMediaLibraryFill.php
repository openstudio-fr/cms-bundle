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

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Hands the media library of the container to `SiteMediaLibrary`, which the
 * sections draw their images through.
 *
 * A Symfony application has no hook that runs when the kernel boots, short of
 * a bundle class, and the module has none before step 8: the library is handed
 * over at the first thing a process does, before any route, controller or
 * command runs: a request, or a command of the console. The library is passed
 * as a closure, so that nothing is built before an image is asked for.
 */
final readonly class SiteMediaLibraryFill
{
    public function __construct(
        #[AutowireServiceClosure(MediaLibrary::class)]
        private \Closure $library,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
    #[AsEventListener(event: ConsoleEvents::COMMAND, priority: 4096)]
    public function __invoke(): void
    {
        SiteMediaLibrary::from($this->library);
    }
}
