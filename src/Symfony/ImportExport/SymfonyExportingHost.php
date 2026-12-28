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

namespace OpenStudio\CmsBundle\Symfony\ImportExport;

use Composer\InstalledVersions;
use OpenStudio\CmsBundle\ImportExport\ExportingHost;

/**
 * An application that installs the bundle with Composer: its export carries the version of the bundle.
 */
final readonly class SymfonyExportingHost implements ExportingHost
{
    private const string PACKAGE = 'openstudio/cms-bundle';

    public function version(): string
    {
        return InstalledVersions::isInstalled(self::PACKAGE) ? (string) InstalledVersions::getPrettyVersion(self::PACKAGE) : '';
    }
}
