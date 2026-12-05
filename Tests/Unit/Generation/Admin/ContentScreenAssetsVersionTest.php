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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Admin;

use OpenStudio\CmsBundle\Generation\Admin\ContentScreen;
use PHPUnit\Framework\TestCase;

/**
 * The version the content screen puts on its scripts and stylesheet follows their files, read at the root of the
 * bundle three folders up from `src/Generation/Admin/`: a path one level off finds no file, and every version would
 * then be the same.
 */
final class ContentScreenAssetsVersionTest extends TestCase
{
    private const array FILES = ['content-editor.js', 'content-editor.css', 'media-picker.js', 'image-crop.js', 'section-form.js'];

    public function testTheVersionIsReadFromTheFilesOfTheScreen(): void
    {
        $assets = \dirname(__DIR__, 4).'/templates/backOffice/default-twig/assets/';

        foreach (self::FILES as $file) {
            self::assertFileExists($assets.$file);
        }

        $times = array_map(static fn (string $file): string => (string) filemtime($assets.$file), self::FILES);
        $none = array_map(static fn (): string => '', self::FILES);

        self::assertSame(substr(hash('xxh3', implode('', $times)), 0, 12), self::version());
        self::assertNotSame(substr(hash('xxh3', implode('', $none)), 0, 12), self::version(), 'The files are found.');
    }

    private static function version(): string
    {
        $version = (new \ReflectionMethod(ContentScreen::class, 'assetsVersion'))->invoke(null);
        self::assertIsString($version);

        return $version;
    }
}
