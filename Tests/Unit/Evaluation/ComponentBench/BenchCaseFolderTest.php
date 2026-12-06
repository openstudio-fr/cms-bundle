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

namespace OpenStudio\CmsBundle\Tests\Unit\Evaluation\ComponentBench;

use OpenStudio\CmsBundle\Evaluation\ComponentBench\BenchCase;
use PHPUnit\Framework\TestCase;

/**
 * The cases of the bench are in `docs/`, which the archive of the package leaves out: on an installed bundle the run and
 * check commands say where the cases are instead of finding none.
 */
final class BenchCaseFolderTest extends TestCase
{
    public function testAMissingFolderOfCasesIsRefusedAndSaysTheCasesAreInTheRepository(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the cases of the bench are in the repository openstudio-fr/cms-bundle');

        BenchCase::loadAll(sys_get_temp_dir().'/no-bench-cases-'.bin2hex(random_bytes(4)));
    }

    public function testTheFolderOfTheCloneHoldsTheCases(): void
    {
        self::assertNotEmpty(BenchCase::loadAll(\dirname(__DIR__, 4).'/docs/evaluation/components/cases'));
    }
}
