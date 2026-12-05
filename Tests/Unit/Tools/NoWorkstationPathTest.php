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
 * The measure scripts of `tools/` read the host from the environment: none writes the path of a workstation, which a
 * public repository would show.
 */
final class NoWorkstationPathTest extends TestCase
{
    private const string WORKSTATION_PATH = '#/(?:home|Users)/[A-Za-z0-9._-]+/#';

    public function testNoFileOfToolsNamesTheAbsolutePathOfAWorkstation(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(BundleFiles::path('tools'), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file->isFile()) {
                continue;
            }

            foreach (file($file->getPathname(), \FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
                if (1 === preg_match(self::WORKSTATION_PATH, $line)) {
                    $found[] = substr($file->getPathname(), \strlen(BundleFiles::root()) + 1).':'.($index + 1);
                }
            }
        }

        self::assertSame([], $found, "A file of tools/ names the absolute path of a workstation (read the host from CMS_HOST_DIR):\n".implode("\n", $found));
    }

    public function testTheRuleSeesThePathsOfAWorkstation(): void
    {
        self::assertSame(1, preg_match(self::WORKSTATION_PATH, "HOST = '/home/someone/work'"));
        self::assertSame(1, preg_match(self::WORKSTATION_PATH, 'cd /Users/someone/work'));
        self::assertSame(0, preg_match(self::WORKSTATION_PATH, 'cwd=HOST, /var/www/html/packages'));
    }
}
