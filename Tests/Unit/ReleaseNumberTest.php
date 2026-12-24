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

namespace OpenStudio\CmsBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Packagist indexed the tags of TheliaCMS as versions of this bundle once, and
 * serves the commit it knows again when a tag of the same name is pushed: such
 * a number would install an old Thelia module in place of the bundle.
 */
final class ReleaseNumberTest extends TestCase
{
    public function testTheLastReleaseDoesNotTakeANumberPackagistKeepsForAnotherCommit(): void
    {
        $changelog = (string) file_get_contents(\dirname(__DIR__, 2).'/CHANGELOG.md');

        self::assertSame(1, preg_match('/^## \[(\d[^\]]*)\]/m', $changelog, $last), 'The changelog names a release.');
        self::assertFalse(self::isTaken($last[1]), \sprintf('Packagist keeps %s for a tag of TheliaCMS: take another number.', $last[1]));
    }

    public function testTheNumbersOfTheliaCmsAreKnownAsTaken(): void
    {
        foreach (['1.0.0', '1.0.0-alpha.1', '1.5.0', '1.6.0', '1.6.2', '2.4.0', '2.43.1'] as $number) {
            self::assertTrue(self::isTaken($number), $number);
        }

        foreach (['1.4.0', '1.5.1', '1.6.3', '1.7.0', '2.0.0', '2.44.0', '3.0.0'] as $number) {
            self::assertFalse(self::isTaken($number), $number);
        }
    }

    private static function isTaken(string $number): bool
    {
        return \in_array($number, ['1.0.0', '1.0.0-alpha.1', '1.5.0', '1.6.0', '1.6.1', '1.6.2'], true)
            || (version_compare($number, '2.4.0', '>=') && version_compare($number, '2.43.1', '<='));
    }
}
