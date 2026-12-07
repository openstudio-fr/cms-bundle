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

namespace OpenStudio\CmsBundle\Tests\Unit\Tools;

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\TestCase;

/**
 * The bundle is tested without the module, and its demonstration host compares the tables of the Symfony adapter to
 * the schema of the module: it reads a copy kept in the bundle. This holds the copy equal to the file of the module.
 */
final class SchemaReferenceTest extends TestCase
{
    public function testTheCopyOfTheBundleIsTheFileOfTheModuleByteForByte(): void
    {
        $reference = BundleFiles::path('Tests/Fixtures/storage/TheliaMain.sql');
        $schema = BundleFiles::path('thelia-module/Config/TheliaMain.sql');

        self::assertFileExists($reference);
        self::assertFileExists($schema);
        self::assertSame(
            file_get_contents($schema),
            file_get_contents($reference),
            'The schema of reference of the bundle differs from thelia-module/Config/TheliaMain.sql: copy the file over it (cp thelia-module/Config/TheliaMain.sql Tests/Fixtures/storage/TheliaMain.sql).',
        );
    }
}
