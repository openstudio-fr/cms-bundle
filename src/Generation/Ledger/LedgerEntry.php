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

namespace OpenStudio\CmsBundle\Generation\Ledger;

/**
 * A row of the ledger as stored: its id, its values, its dates. The dates are
 * null on a row written before they were stamped.
 */
final readonly class LedgerEntry
{
    public function __construct(
        public int $id,
        public LedgerValues $values,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
