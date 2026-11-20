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

namespace OpenStudio\CmsBundle\Probe;

use OpenStudio\CmsBundle\Content\Prop;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

final class Clean
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function answer(?Prop $prop): Response
    {
        $this->logger->info(\sprintf('%d', \strlen((string) \PHP_VERSION_ID)));

        return new Response(null === $prop ? '' : self::class);
    }
}
