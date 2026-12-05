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

namespace OpenStudio\CmsBundle\Tests\Unit\Zone;

use OpenStudio\CmsBundle\Zone\HeaderZonePlaceWriter;
use PHPUnit\Framework\TestCase;

final class HeaderZoneThemeHookTest extends TestCase
{
    public function testItAnswersTheHeaderHookOfTheThemeAndNothingElse(): void
    {
        $hook = (new \ReflectionClass(HeaderZonePlaceWriter::class))->newInstanceWithoutConstructor();

        self::assertTrue($hook->writes('layout.header.bottom'));
        self::assertFalse($hook->writes('layout.footer.top'));
        self::assertFalse($hook->writes('layout.header.top'));
        // A hook it does not answer never reaches the database.
        self::assertSame('', $hook->write('layout.footer.top', []));
    }
}
