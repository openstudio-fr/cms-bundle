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

use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;

/**
 * A file an administrator sent, from its check to the report of its import.
 */
final readonly class WaitingTransfer
{
    public function __construct(
        public string $token,
        public string $name,
        public string $sha256,
        public ImportOptions $options,
        public TransferStage $stage,
        /** What the check found, then what the import did; null until the check has ended. */
        public ?ImportReport $report,
        /** The file on this server; gone once imported. */
        public string $path,
    ) {
    }
}
