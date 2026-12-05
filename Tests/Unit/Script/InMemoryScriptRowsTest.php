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

namespace OpenStudio\CmsBundle\Tests\Unit\Script;

use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Tests\Contract\Script\ScriptRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryScriptRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The double the unit tests of the core read their snippets from holds to the
 * contract of the storage, as the adapters do.
 */
final class InMemoryScriptRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use ScriptRowsContract;

    private InMemoryScriptRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryScriptRows();
    }

    protected function scriptRows(): ScriptRows
    {
        return $this->rows;
    }

    protected function storedScriptDates(int $id): array
    {
        return $this->rows->dates($id);
    }
}
