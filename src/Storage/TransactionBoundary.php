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

namespace OpenStudio\CmsBundle\Storage;

/**
 * The transactions of the one connection a host shares between the core and
 * its own tables: the storage of every aggregate and the addresses of the pages
 * write through it, so that one unit of work holds them all.
 *
 * A begin inside an open transaction joins it, as the connection of the host
 * nests them.
 */
interface TransactionBoundary
{
    public function begin(): void;

    public function commit(): void;

    public function rollBack(): void;
}
