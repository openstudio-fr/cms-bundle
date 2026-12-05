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
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTag;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaTags;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Media\MediaTagsContract;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The tags of the media library on a Symfony application: rows of
 * `cms_media_tag`, `cms_media_tag_title` and `cms_media_tag_link`, the records
 * to tag being stored in the library.
 */
final class DbalMediaTagsTest extends KernelTestCase
{
    use MediaTagsContract;

    private ?MediaTags $tags = null;

    protected function setUp(): void
    {
        $this->tags = null;

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM '.DbalMediaLibrary::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalMediaTags::TABLE);
    }

    public function testTitledLikeReadsABackslashAsTheCharacterItIs(): void
    {
        $tags = $this->tags();
        $path = $tags->create(['fr_FR' => 'C:\\temp']);
        $tags->create(['fr_FR' => '100% cotton']);

        self::assertSame([$path], $tags->titledLike('\\'));
    }

    public function testATagCreatedWithNoTitleHasNone(): void
    {
        $id = $this->tags()->create([], '#000000');

        self::assertEquals([$id => new MediaTag($id, [], '#000000')], $this->tags()->findMany([$id]));
    }

    protected function tags(): MediaTags
    {
        $tags = self::getContainer()->get('test.'.MediaTags::class);
        self::assertInstanceOf(DbalMediaTags::class, $tags);

        return $this->tags ??= $tags;
    }

    protected function aRecordToTag(): int
    {
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);

        return $library->store(MediaFiles::raster('png'), 'To tag', 'fr_FR')->id;
    }
}
