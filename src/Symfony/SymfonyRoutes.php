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

namespace OpenStudio\CmsBundle\Symfony;

use OpenStudio\CmsBundle\Symfony\Media\MediaController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The routes of the Symfony adapter, which the application adds to its own:
 * the addresses of `MediaAddresses`, served by `MediaController`.
 */
final class SymfonyRoutes
{
    public static function configure(RoutingConfigurator $routes): void
    {
        $routes->add('openstudio_cms_media_image', '/image-library/{id}/{region}/{size}/{rotation}/{quality}.{format}')
            ->controller([MediaController::class, 'image'])
            ->methods(['GET', 'HEAD'])
            ->requirements(['id' => '\d{1,18}', 'region' => '[^/]+', 'size' => '[^/]+', 'rotation' => '[^/]+', 'quality' => '[^/.]+', 'format' => '[A-Za-z0-9]+']);

        $routes->add('openstudio_cms_media_video', '/video-library/{id}.mp4')
            ->controller([MediaController::class, 'video'])
            ->methods(['GET', 'HEAD'])
            ->requirements(['id' => '\d{1,18}']);
    }
}
