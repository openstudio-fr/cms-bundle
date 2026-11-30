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

namespace OpenStudio\CmsBundle\Symfony\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminAssetSource;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The assets of the screens on a Symfony host: the route `cms.admin_asset`, served by `AdminAssetController`.
 * The bundle asks nothing of the host for them (no AssetMapper, no build); a host that wants them under its own
 * pipeline replaces this service.
 */
final readonly class SymfonyAdminAssets implements AdminAssets
{
    /** The route name, imported by `SymfonyRoutes`. */
    public const string ROUTE = 'cms.admin_asset';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function url(string $path): string
    {
        return $this->urls->generate(self::ROUTE, ['path' => preg_replace('#^assets/#', '', $path)]);
    }

    public function version(string $path): string
    {
        return AdminAssetSource::versionOf($path);
    }
}
