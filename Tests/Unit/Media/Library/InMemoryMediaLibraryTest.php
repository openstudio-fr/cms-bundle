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

namespace TheliaCMS\Tests\Unit\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Contract\Media\MediaLibraryContract;
use TheliaCMS\Tests\Contract\Media\MediaTagsContract;
use TheliaCMS\Tests\Support\InMemoryMediaLibrary;
use TheliaCMS\Tests\Support\InMemoryMediaTags;
use TheliaCMS\Tests\Support\MediaFiles;

/**
 * The doubles the unit tests read the media library from keep the contract of
 * the adapters.
 */
final class InMemoryMediaLibraryTest extends TestCase
{
    use MediaLibraryContract;
    use MediaTagsContract;

    private ?InMemoryMediaTags $tags = null;

    private ?InMemoryMediaLibrary $library = null;

    protected function library(): MediaLibrary
    {
        return $this->library ??= new InMemoryMediaLibrary($this->inMemoryTags());
    }

    protected function tags(): MediaTags
    {
        return $this->inMemoryTags();
    }

    /** The double has no other object that uses a record: nothing to mark. */
    protected function inUse(int $record): void
    {
    }

    protected function aRecordToTag(): int
    {
        return $this->library()->store(MediaFiles::raster('png'), 'To tag', 'fr_FR')->id;
    }

    private function inMemoryTags(): InMemoryMediaTags
    {
        return $this->tags ??= new InMemoryMediaTags();
    }
}
