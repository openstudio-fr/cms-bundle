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

namespace App\Tests\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Symfony\Settings\ConfiguredHostValues;
use OpenStudio\CmsBundle\Symfony\Settings\SiteConfiguration;
use OpenStudio\CmsBundle\Tests\Contract\Settings\HostValuesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The values of the site in a Symfony application: they come from its
 * configuration, given to SymfonyServices::configure().
 */
final class ConfiguredHostValuesTest extends KernelTestCase
{
    use HostValuesContract;

    public function testTheApplicationGivesItsValuesThroughTheContainer(): void
    {
        $host = self::getContainer()->get('test.'.HostValues::class);
        self::assertInstanceOf(HostValues::class, $host);

        // As src/Kernel.php configures them.
        self::assertSame('OpenStudio CMS demo', $host->siteName());
        self::assertSame('https://demo.example', $host->siteUrl());
        self::assertSame(4, $host->senderRateLimit()->attempts);
    }

    protected function hostWith(array $values): HostValues
    {
        // The container is built once from its configuration: each case builds
        // the adapter on a configuration of its own.
        return new ConfiguredHostValues(new SiteConfiguration(...$values));
    }
}
