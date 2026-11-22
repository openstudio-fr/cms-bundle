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

namespace OpenStudio\CmsBundle\Symfony\Storage;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;

/**
 * The transactions of the DBAL connection of the application, the one the
 * tables of the bundle are written through. DBAL nests with savepoints.
 */
final readonly class DbalTransactionBoundary implements TransactionBoundary
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function begin(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollBack(): void
    {
        $this->connection->rollBack();
    }
}
