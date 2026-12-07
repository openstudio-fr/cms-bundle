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
 * The rule that keeps the content independent of the generation runs in two analyses: the one of the bundle and the one
 * of the module, which, mirrored alone at the root of TheliaCMS, cannot read the tests of the bundle (its archive leaves
 * them out). The module keeps a copy; the two are the same file but for the namespace line.
 */
final class ModuleRuleCopyTest extends TestCase
{
    private const string RULE = 'ContentDoesNotDependOnGenerationRule.php';

    public function testTheCopyOfTheModuleIsTheRuleOfTheBundleButForItsNamespace(): void
    {
        $bundle = (string) file_get_contents(BundleFiles::path('Tests/PHPStan/'.self::RULE));
        $module = (string) file_get_contents(BundleFiles::path('thelia-module/Tests/PHPStan/'.self::RULE));

        self::assertNotSame('', $bundle);
        self::assertSame(1, substr_count($bundle, "\nnamespace OpenStudio\\CmsBundle\\Tests\\PHPStan;\n"));
        self::assertSame(1, substr_count($module, "\nnamespace TheliaCMS\\Tests\\PHPStan;\n"), 'The copy of the module sits in the namespace of the tests of the module.');
        self::assertSame(
            $bundle,
            str_replace("\nnamespace TheliaCMS\\Tests\\PHPStan;\n", "\nnamespace OpenStudio\\CmsBundle\\Tests\\PHPStan;\n", $module),
            'thelia-module/Tests/PHPStan/'.self::RULE.' differs from Tests/PHPStan/'.self::RULE.' (copy the rule over it and change its namespace line only).',
        );
    }
}
