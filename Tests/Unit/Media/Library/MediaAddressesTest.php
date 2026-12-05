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

namespace OpenStudio\CmsBundle\Tests\Unit\Media\Library;

use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use PHPUnit\Framework\TestCase;

/**
 * The addresses a page points at a record by: the contents of the pages keep
 * them, so every host gives these and no others.
 */
final class MediaAddressesTest extends TestCase
{
    public function testARasterIsAddressedInItsStoredFormat(): void
    {
        self::assertSame('/image-library/12/full/max/0/default.png', MediaAddresses::of($this->record(12, 'abc.png', 'image/png')));
        self::assertSame('/image-library/13/full/max/0/default.jpg', MediaAddresses::of($this->record(13, 'abc.jpg', 'image/jpeg')));
        self::assertSame('/image-library/14/full/max/0/default.webp', MediaAddresses::of($this->record(14, 'abc.WEBP', 'image/webp')));
    }

    public function testARasterCanBeAskedInAnotherFormat(): void
    {
        self::assertSame('/image-library/12/full/max/0/default.webp', MediaAddresses::of($this->record(12, 'abc.png', 'image/png'), 'webp'));
    }

    public function testADrawingIsAddressedUnderSvgOnly(): void
    {
        $drawing = $this->record(5, 'abc.svg', 'image/svg+xml');

        self::assertSame('/image-library/5/full/max/0/default.svg', MediaAddresses::of($drawing));
        self::assertSame('/image-library/5/full/max/0/default.svg', MediaAddresses::of($drawing, 'png'));
    }

    public function testEveryVideoIsAddressedAsAnMp4(): void
    {
        self::assertSame('/video-library/7.mp4', MediaAddresses::of($this->record(7, 'abc.mp4', 'video/mp4')));
        self::assertSame('/video-library/8.mp4', MediaAddresses::of($this->record(8, 'abc.mov', 'video/quicktime')));
        self::assertSame('/video-library/9.mp4', MediaAddresses::of($this->record(9, 'abc.webm', 'video/webm'), 'png'));
    }

    public function testARecordWithNoFileHasNoAddress(): void
    {
        self::assertNull(MediaAddresses::of($this->record(3, null, null)));
        self::assertNull(MediaAddresses::of($this->record(4, null, 'video/mp4')));
        self::assertNull(MediaAddresses::of($this->record(3, 'withoutextension', 'image/png')));
    }

    public function testTheVariantsAreWrittenInTheOrderOfTheAddress(): void
    {
        self::assertSame('/image-library/4/square/200,/90/gray.jpg', MediaAddresses::image(4, 'jpg', 'square', '200,', '90', 'gray'));
        self::assertSame('/image-library/4/full/max/0/default.png', MediaAddresses::image(4, 'png'));
        self::assertSame('/video-library/4.mp4', MediaAddresses::video(4));
    }

    private function record(int $id, ?string $fileName, ?string $mimeType): MediaRecord
    {
        return new MediaRecord($id, $fileName, $mimeType, null, null, null, false, []);
    }
}
