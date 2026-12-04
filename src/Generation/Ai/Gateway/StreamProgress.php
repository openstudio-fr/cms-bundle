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
 * Something arrived from the host that is neither text nor the end (a tool call received, say): the stream is alive.
 * It carries nothing and counts for no character; a reader that tells a stream cut half way from one that failed
 * before anything came takes it as something received.
 */
final readonly class StreamProgress
{
}
