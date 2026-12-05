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

namespace App\Tests\Media;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\MediaOrder;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaIntakeContract;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaLibraryContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The records and files of the media library on a Symfony application: rows of
 * `cms_media` and `cms_media_text`, files in the directory of the application,
 * emptied before each test.
 */
final class DbalMediaLibraryTest extends KernelTestCase
{
    use MediaIntakeContract;
    use MediaLibraryContract;

    private ?MediaLibrary $library = null;

    private ?MediaTags $tags = null;

    protected function setUp(): void
    {
        $this->library = null;
        $this->tags = null;

        $this->connection()->executeStatement('DELETE FROM '.DbalMediaLibrary::TABLE);
        $this->connection()->executeStatement('DELETE FROM cms_media_tag');

        foreach ($this->storedFiles() as $name) {
            unlink($this->directory().'/'.$name);
        }
    }

    protected function library(): MediaLibrary
    {
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(DbalMediaLibrary::class, $library);

        return $this->library ??= $library;
    }

    protected function tags(): MediaTags
    {
        $tags = self::getContainer()->get('test.'.MediaTags::class);
        self::assertInstanceOf(MediaTags::class, $tags);

        return $this->tags ??= $tags;
    }

    public function testMatchingReadsABackslashAsTheCharacterItIs(): void
    {
        $library = $this->library();
        $path = $library->store(MediaFiles::raster('png'), 'Folder C:\\temp', 'fr_FR')->id;
        $sale = $library->store(MediaFiles::raster('png'), 'Sale 100% off', 'fr_FR')->id;

        self::assertSame([$path], $library->matching([$path, $sale], new MediaCriteria(text: '\\')));
        self::assertSame([$path], $library->matching([$path, $sale], new MediaCriteria(text: 'c:\\t')));
    }

    public function testABlankTitleInTheFallbackLocaleIsMissingToo(): void
    {
        $library = $this->library();
        $blank = $library->store(MediaFiles::raster('png'), 'zzz', 'fr_FR')->id;
        $library->describe($blank, 'fr_FR', new MediaTexts('   ', null, null));
        $library->describe($blank, 'en_US', new MediaTexts('   ', null, null));
        $named = $library->store(MediaFiles::raster('png'), '!first', 'fr_FR')->id;

        // The stored name of the first stands for its title, after a title that opens with a mark: blank spaces would come before it.
        self::assertSame([$named, $blank], $library->ordered([$blank, $named], MediaOrder::Title, 'fr_FR', 'en_US', 0, 10));
    }

    /** The application has no table of usage: nothing marks a record as in use. */
    protected function inUse(int $record): void
    {
    }

    protected function storedFiles(): array
    {
        if (!is_dir($this->directory())) {
            return [];
        }

        return array_values(array_diff(scandir($this->directory()) ?: [], ['.', '..']));
    }

    protected function recordCount(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalMediaLibrary::TABLE);
    }

    private function directory(): string
    {
        $directory = self::getContainer()->getParameter('openstudio_cms.media_directory');
        self::assertIsString($directory);
        self::assertStringStartsWith(sys_get_temp_dir(), $directory);

        return $directory;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
