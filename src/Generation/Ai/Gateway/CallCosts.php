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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * What a call cost, by the id of its line in the usage log of the host.
 */
interface CallCosts
{
    /**
     * The cost as a decimal string, null when the host does not know it or has no line for this id.
     */
    public function of(int $logId): ?string;

    /**
     * Whether the host keeps a cost for its calls at all: a screen that shows one says nothing of it when it does not,
     * rather than a cost of zero.
     */
    public function known(): bool;
}
