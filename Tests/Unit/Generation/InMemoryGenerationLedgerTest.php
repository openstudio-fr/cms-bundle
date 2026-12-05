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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationLedgerContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryGenerationLedger;

/**
 * The double the unit tests of the core read the ledger from holds to the
 * contract of the storage, as the adapters do.
 */
final class InMemoryGenerationLedgerTest extends TestCase
{
    use ClockSensitiveTrait;
    use GenerationLedgerContract;

    private InMemoryGenerationLedger $ledger;

    protected function setUp(): void
    {
        $this->ledger = new InMemoryGenerationLedger();
    }

    protected function ledger(): GenerationLedger
    {
        return $this->ledger;
    }
}
