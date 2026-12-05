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

namespace OpenStudio\CmsBundle\Tests\Unit\PHPStan;

use OpenStudio\CmsBundle\Tests\PHPStan\CoreNamesNoHostClassRule;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<CoreNamesNoHostClassRule>
 */
final class CoreNamesNoHostClassRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new CoreNamesNoHostClassRule();
    }

    public function testAClassOrAConstantOfAHostNamedInTheCoreIsRefused(): void
    {
        $this->analyse([BundleFiles::path('Tests/PHPStan/data/core-names-host.php')], [
            ['Propel\Runtime\Connection\ConnectionInterface is not a class the core may name: the core names no class of a host.', 17],
            ['Thelia\Model\Lang is not a class the core may name: the core names no class of a host.', 18],
            ['Thelia\Model\Lang is not a class the core may name: the core names no class of a host.', 22],
            ['Propel\Runtime\Connection\ConnectionInterface is not a class the core may name: the core names no class of a host.', 22],
            ['TheliaCMS\Page\Admin\CmsActivityLog is not a class the core may name: the core names no class of a host.', 29],
            ['THELIA_LOCAL_DIR is a constant of Thelia: the core names no constant of a host.', 34],
        ]);
    }

    public function testTheCoreMayNameItselfPhpAndTheLibrariesOfASymfonyApplication(): void
    {
        $this->analyse([BundleFiles::path('Tests/PHPStan/data/core-clean.php')], []);
    }

    public function testTheTestsOfTheBundleSitUnderTheCoreNamespaceAndMayNameAHost(): void
    {
        $this->analyse([BundleFiles::path('Tests/PHPStan/data/core-tests-name-host.php')], []);
    }

    public function testTheTheliaAdapterMayNameThelia(): void
    {
        $this->analyse([BundleFiles::path('Tests/PHPStan/data/adapter-names-host.php')], []);
    }
}
