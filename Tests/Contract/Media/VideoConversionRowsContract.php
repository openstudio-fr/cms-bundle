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

namespace OpenStudio\CmsBundle\Tests\Contract\Media;

use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoFailure;

/**
 * The contract of the storage of the conversions of the videos, written once
 * and run with each adapter: one conversion per video, dates from the clock
 * of the core.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait VideoConversionRowsContract
{
    abstract protected function conversions(): VideoConversionRows;

    /**
     * `created_at` and `updated_at` of the row, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedConversionDates(int $conversionId): array;

    /** The last video id aVideo() gave. */
    private int $lastVideo = 0;

    public function testAQueuedVideoIsProcessingWithNoReasonNorPoster(): void
    {
        $video = $this->aVideo();
        $id = $this->conversions()->queue($video);

        self::assertEquals(new VideoConversion($id, $video, VideoConversionStatus::Processing), $this->conversions()->find($id));
    }

    public function testAnUnknownConversionIsNotFound(): void
    {
        $id = $this->conversions()->queue($this->aVideo());

        self::assertNull($this->conversions()->find($id + 1000));
    }

    public function testAFinishedConversionIsReadyWithItsPosterIfOneWasTaken(): void
    {
        $withPoster = $this->aVideo();
        $withoutPoster = $this->aVideo();
        $first = $this->conversions()->queue($withPoster);
        $second = $this->conversions()->queue($withoutPoster);

        $this->conversions()->finish($first, 4242);
        $this->conversions()->finish($second, null);

        self::assertEquals(new VideoConversion($first, $withPoster, VideoConversionStatus::Ready, 4242), $this->conversions()->find($first));
        self::assertEquals(new VideoConversion($second, $withoutPoster, VideoConversionStatus::Ready), $this->conversions()->find($second));

        $this->conversions()->fail($second, VideoFailure::Unexpected, 'RuntimeException');
        $this->conversions()->finish($second, null);

        self::assertEquals(new VideoConversion($second, $withoutPoster, VideoConversionStatus::Ready), $this->conversions()->find($second), 'Finished, a conversion keeps no reason.');
    }

    public function testAFailedConversionKeepsItsReasonAndItsDetail(): void
    {
        $video = $this->aVideo();
        $other = $this->aVideo();
        $id = $this->conversions()->queue($video);
        $otherId = $this->conversions()->queue($other);

        $this->conversions()->fail($id, VideoFailure::ConversionFailed, 'Invalid data found when processing input');
        $this->conversions()->fail($otherId, VideoFailure::FfmpegMissing, null);

        self::assertEquals(new VideoConversion($id, $video, VideoConversionStatus::Failed, null, VideoFailure::ConversionFailed, 'Invalid data found when processing input'), $this->conversions()->find($id));
        self::assertEquals(new VideoConversion($otherId, $other, VideoConversionStatus::Failed, null, VideoFailure::FfmpegMissing), $this->conversions()->find($otherId));
    }

    public function testQueueingAVideoAgainStartsItsConversionAgainUnderTheSameId(): void
    {
        $video = $this->aVideo();
        $id = $this->conversions()->queue($video);
        $this->conversions()->finish($id, 77);

        self::assertSame($id, $this->conversions()->queue($video));
        self::assertEquals(new VideoConversion($id, $video, VideoConversionStatus::Processing, 77), $this->conversions()->find($id), 'The poster stays until the next one is taken.');

        $this->conversions()->fail($id, VideoFailure::Unexpected, 'RuntimeException');

        self::assertSame($id, $this->conversions()->queue($video));
        self::assertEquals(new VideoConversion($id, $video, VideoConversionStatus::Processing, 77), $this->conversions()->find($id), 'Neither reason nor detail is left.');
    }

    public function testTheConversionsOfVideosComeByVideoWithoutTheVideosThatHaveNone(): void
    {
        $first = $this->aVideo();
        $second = $this->aVideo();
        $none = $this->aVideo();
        $firstId = $this->conversions()->queue($first);
        $secondId = $this->conversions()->queue($second);
        $this->conversions()->finish($secondId, null);

        $conversions = $this->conversions()->ofVideos([$second, $none, $first]);
        ksort($conversions);

        self::assertEquals([
            $first => new VideoConversion($firstId, $first, VideoConversionStatus::Processing),
            $second => new VideoConversion($secondId, $second, VideoConversionStatus::Ready),
        ], $conversions);
        self::assertSame([], $this->conversions()->ofVideos([]));
    }

    public function testForgettingAVideoTakesItsConversionAlone(): void
    {
        $gone = $this->aVideo();
        $kept = $this->aVideo();
        $goneId = $this->conversions()->queue($gone);
        $keptId = $this->conversions()->queue($kept);

        $this->conversions()->forgetVideo($gone);
        $this->conversions()->forgetVideo($this->aVideo());

        self::assertNull($this->conversions()->find($goneId));
        self::assertNotNull($this->conversions()->find($keptId));
    }

    public function testQueueingStampsBothDatesAndEveryLaterWriteTheChange(): void
    {
        self::mockTime('2026-05-01 08:00:00');
        $video = $this->aVideo();
        $id = $this->conversions()->queue($video);

        self::assertSame(['2026-05-01 08:00:00', '2026-05-01 08:00:00'], $this->storedConversionDates($id));

        self::mockTime('2026-05-01 08:20:00');
        $this->conversions()->fail($id, VideoFailure::FileMissing, null);

        self::assertSame(['2026-05-01 08:00:00', '2026-05-01 08:20:00'], $this->storedConversionDates($id));

        self::mockTime('2026-05-02 09:00:00');
        $this->conversions()->queue($video);

        self::assertSame(['2026-05-01 08:00:00', '2026-05-02 09:00:00'], $this->storedConversionDates($id));

        self::mockTime('2026-05-02 09:05:00');
        $this->conversions()->finish($id, null);

        self::assertSame(['2026-05-01 08:00:00', '2026-05-02 09:05:00'], $this->storedConversionDates($id));
    }

    private function aVideo(): int
    {
        if (0 === $this->lastVideo) {
            $this->lastVideo = random_int(1000000, 1900000000);
        }

        return ++$this->lastVideo;
    }
}
