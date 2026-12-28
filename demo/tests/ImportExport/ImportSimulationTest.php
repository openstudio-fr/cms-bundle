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

namespace App\Tests\ImportExport;

use App\Tests\Support\RecordingLogger;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportSimulationContract;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSimulationTest extends KernelTestCase
{
    use ImportSimulationContract;
    use TransfersASymfonySite;

    public function testASimulationWritesNoLineInTheActivityLogAndEmptiesNoCache(): void
    {
        $purger = self::getContainer()->get(RecordingCachePurger::class);
        self::assertInstanceOf(RecordingCachePurger::class, $purger);
        $purger->purged = [];
        RecordingLogger::$lines = [];
        $importer = $this->serviceOfTheSite(SiteImporter::class);

        $importer->simulate($this->file(), new ImportOptions());

        self::assertSame([], $this->recorded());
        self::assertSame([], $purger->purged);

        $importer->import($this->file(), new ImportOptions());

        self::assertNotSame([], $this->recorded(), 'The import does, once it has committed.');
        self::assertNotSame([], $purger->purged);
    }

    protected function whatTheHostKeeps(): array
    {
        // Every table of the application is one of the product.
        return [];
    }

    /**
     * @return list<string>
     */
    private function recorded(): array
    {
        return array_values(array_filter(array_map(static fn (array $line): string => (string) ($line['context']['action'] ?? $line[2]['action'] ?? ''), RecordingLogger::$lines)));
    }
}
