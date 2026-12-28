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

namespace OpenStudio\CmsBundle\ImportExport\Admin;

/**
 * Where a file sent by an administrator has got to.
 */
enum TransferStage: string
{
    /** Checked, and waiting for the click that imports it. */
    case Checked = 'checked';

    /** Taken by an import that has not ended, or that was killed. */
    case Running = 'running';

    case Imported = 'imported';
}
