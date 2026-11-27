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

namespace OpenStudio\CmsBundle\Partial;

use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The address the editor reads the records of a reference prop from: an admin route. A host with no admin screens (a
 * Symfony application before step 6) has no such route, and a block must still be drawn on the page: the source is then
 * empty, which only the editor reads.
 */
final class EditorSource
{
    public static function of(UrlGeneratorInterface $urls, string $route): string
    {
        try {
            return $urls->generate($route);
        } catch (RouteNotFoundException) {
            return '';
        }
    }
}
