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

namespace OpenStudio\CmsBundle\Tests\Unit\Log;

use OpenStudio\CmsBundle\Log\LogPrefix;
use PHPUnit\Framework\TestCase;

/**
 * The messages the core writes to the log name the product, whatever the host: one constant, no literal prefix of the
 * Thelia adapter left in `src/`.
 */
final class LogPrefixTest extends TestCase
{
    public function testTheCoreNamesTheProduct(): void
    {
        self::assertSame('OpenStudioCMS: ', LogPrefix::CORE);
    }

    public function testNoMessageOfTheCoreBeginsWithThePrefixOfTheHostAdapter(): void
    {
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3).'/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (1 === preg_match('/[\'"]TheliaCMS:/', $line)) {
                    $found[] = substr($file->getPathname(), \strlen(\dirname(__DIR__, 3)) + 1).':'.($number + 1);
                }
            }
        }

        self::assertSame([], $found, 'A message of the core is prefixed by LogPrefix::CORE.');
    }
}
