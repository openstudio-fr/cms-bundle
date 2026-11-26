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

use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Symfony\Settings\SiteFiles;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * The directories of the files of the pages and of the fonts: a parameter each,
 * else a folder of the media directory.
 */
final class SiteFilesTest extends KernelTestCase
{
    public function testTheContainerKeepsThePageDocumentsAndTheFontsUnderTheMediaDirectory(): void
    {
        $media = self::getContainer()->getParameter(SymfonyServices::MEDIA_DIRECTORY);

        self::assertSame($media.'/page-documents/', self::getContainer()->get('test.'.PageDocumentStorage::class)->directory());
        self::assertInstanceOf(SiteFonts::class, self::getContainer()->get('test.'.SiteFonts::class));
        self::assertSame($media.'/fonts', (new SiteFiles(new ParameterBag([SymfonyServices::MEDIA_DIRECTORY => $media])))->fontDirectory());
    }

    public function testEachDirectoryHasItsOwnParameter(): void
    {
        $files = new SiteFiles(new ParameterBag([
            SymfonyServices::MEDIA_DIRECTORY => '/srv/media',
            SymfonyServices::PAGE_DOCUMENT_DIRECTORY => '/srv/docs',
            SymfonyServices::FONT_DIRECTORY => '/srv/type',
        ]));

        self::assertSame('/srv/docs/', $files->pageDocuments()->directory());
        self::assertSame('/srv/type', $files->fontDirectory());
    }

    public function testTheDefaultsFollowTheMediaDirectory(): void
    {
        $files = new SiteFiles(new ParameterBag([SymfonyServices::MEDIA_DIRECTORY => '/srv/media']));

        self::assertSame('/srv/media/page-documents/', $files->pageDocuments()->directory());
        self::assertSame('/srv/media/fonts', $files->fontDirectory());
    }

    public function testAFontStoredThroughTheContainerGoesToTheFontDirectory(): void
    {
        $fonts = self::getContainer()->get('test.'.SiteFonts::class);
        $source = tempnam(sys_get_temp_dir(), 'font-');
        file_put_contents($source, 'wOF2'.str_repeat("\0", 32));
        $stored = $fonts->store(new \Symfony\Component\HttpFoundation\File\UploadedFile($source, 'demo-'.bin2hex(random_bytes(3)).'.woff2', null, \UPLOAD_ERR_OK, true));

        try {
            self::assertFileExists(self::getContainer()->getParameter(SymfonyServices::MEDIA_DIRECTORY).'/fonts/'.$stored);
        } finally {
            $fonts->delete($stored);
            // The media directory holds files only for the tests of the library, which empty it by `unlink()`.
            @rmdir(self::getContainer()->getParameter(SymfonyServices::MEDIA_DIRECTORY).'/fonts');
        }
    }
}
