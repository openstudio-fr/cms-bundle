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
 * What ends a simulated import: thrown once everything is written, so that the unit of work is rolled back. It never
 * leaves the importer.
 *
 * @internal
 */
final class SimulationDone extends \RuntimeException
{
}
