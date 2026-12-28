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

namespace OpenStudio\CmsBundle\ImportExport;

/**
 * The site an export is written by.
 */
interface ExportingHost
{
    /**
     * The version written in the file, for whoever reads it: the import
     * compares the version of the format, never this one.
     */
    public function version(): string;
}
