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
use OpenStudio\CmsBundle\Media\Video\VideoConverter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Plays the message of the queue on a Symfony host that has Messenger: the
 * conversion itself is the one of the bundle. Idle on a host without it.
 */
#[AsMessageHandler]
final readonly class RunVideoConversionHandler
{
    public function __construct(private VideoConverter $converter)
    {
    }

    public function __invoke(RunVideoConversion $message): void
    {
        $this->converter->convert($message->conversionId);
    }
}
