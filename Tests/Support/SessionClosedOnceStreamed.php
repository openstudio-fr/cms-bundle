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

namespace OpenStudio\CmsBundle\Tests\Support;

use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The storage of a session behind a stream: once the stream has written to its
 * buffer, the headers are gone and the session can no longer start, as
 * `session_start()` refuses on a server that sends each event as it comes.
 */
final class SessionClosedOnceStreamed extends MockArraySessionStorage
{
    public function start(): bool
    {
        if (0 < (int) ob_get_length()) {
            throw new \RuntimeException('Failed to start the session because headers have already been sent.');
        }

        return parent::start();
    }
}
