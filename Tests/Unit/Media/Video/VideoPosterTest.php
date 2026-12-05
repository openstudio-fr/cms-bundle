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

namespace OpenStudio\CmsBundle\Tests\Unit\Media\Video;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoPoster;
use PHPUnit\Framework\TestCase;

/**
 * The poster of a video is the image its conversion took, drawn through the
 * library of the site: asked of the rows that were handed to the service, by
 * the id of the video, and nothing when there is nothing to show.
 */
final class VideoPosterTest extends TestCase
{
    /** @var list<list<int>> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->asked = [];
        $library = $this->createStub(MediaLibrary::class);
        $library->method('find')->willReturnCallback(static fn (int $id): ?MediaRecord => \in_array($id, [70, 71], true) ? new MediaRecord($id, 'poster-'.$id.'.png', 'image/png', 800, 600, 1000, false, []) : null);
        SiteMediaLibrary::from(static fn (): MediaLibrary => $library);
    }

    public function testTheAddressIsThatOfThePosterOfTheVideoAskedFor(): void
    {
        $poster = $this->poster([5 => 70, 6 => 71]);

        self::assertSame('/image-library/70/full/max/0/default.png', $poster->addressOf(5));
        self::assertSame('/image-library/71/full/max/0/default.png', $poster->addressOf(6));
        self::assertSame([[5], [6]], $this->asked, 'One read of the rows for the one video, by its id.');
    }

    public function testAnIdWrittenAsDigitsIsTheSameVideo(): void
    {
        self::assertSame('/image-library/71/full/max/0/default.png', $this->poster([6 => 71])->addressOf('6'));
    }

    public function testAVideoWithoutAConversionOrAPosterGivesNone(): void
    {
        $poster = $this->poster([5 => 70, 7 => null]);

        self::assertNull($poster->addressOf(7), 'A conversion that took no poster.');
        self::assertNull($poster->addressOf(8), 'A video never converted.');
    }

    public function testAPosterTheLibraryNoLongerHoldsGivesNone(): void
    {
        self::assertNull($this->poster([5 => 999])->addressOf(5));
    }

    public function testAValueThatIsNotTheIdOfAVideoReadsNothing(): void
    {
        $poster = $this->poster([5 => 70]);

        foreach ([null, 0, -5, '', 'abc', '5a', '-5', 5.0, [5], true] as $value) {
            self::assertNull($poster->addressOf($value), var_export($value, true));
        }

        self::assertSame([], $this->asked);
    }

    /**
     * @param array<int, int|null> $posters the poster of each converted video, by video id
     */
    private function poster(array $posters): VideoPoster
    {
        $rows = $this->createStub(VideoConversionRows::class);
        $rows->method('ofVideos')->willReturnCallback(function (array $ids) use ($posters): array {
            $this->asked[] = $ids;
            $found = [];

            foreach ($ids as $id) {
                if (\array_key_exists($id, $posters)) {
                    $found[$id] = new VideoConversion($id + 1000, $id, VideoConversionStatus::Ready, $posters[$id]);
                }
            }

            return $found;
        });

        return new VideoPoster($rows);
    }
}
