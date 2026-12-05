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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;

/**
 * The contract of the cost of a call, by the id of its line of the usage log of the host.
 */
trait CallCostsContract
{
    /** The port as the host wires it. */
    abstract protected function callCosts(): CallCosts;

    /** A line of the log of the host: its id, with this cost. */
    abstract protected function hostLogged(string $cost): int;

    /** An id no line of the log has. */
    abstract protected function missingLogId(): int;

    public function testALineWithACostGivesItAsADecimalString(): void
    {
        $logId = $this->hostLogged('0.00420000');

        self::assertSame(0.0042, (float) $this->callCosts()->of($logId));
        self::assertIsString($this->callCosts()->of($logId));
    }

    public function testAnIdWithNoLineIsAnUnknownCostNeverZero(): void
    {
        self::assertNull($this->callCosts()->of($this->missingLogId()));
    }
}
