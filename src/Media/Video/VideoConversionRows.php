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

namespace OpenStudio\CmsBundle\Media\Video;

/**
 * The storage of the conversions of the videos: the rows of
 * `cms_video_conversion`, one per video. A write stamps the dates of the row
 * from the clock of the core (Storage\StoredTime).
 */
interface VideoConversionRows
{
    /**
     * Records that the video waits to be converted and gives the id of its
     * conversion. A conversion of the same video already stored (a failed one,
     * a file replaced) starts again under the same id: processing, no reason,
     * no detail; its poster stays until the next one is taken.
     */
    public function queue(int $videoId): int;

    public function find(int $conversionId): ?VideoConversion;

    /**
     * The conversions of these videos, in one read, by video id; a video with
     * none is left out.
     *
     * @param list<int> $videoIds
     *
     * @return array<int, VideoConversion>
     */
    public function ofVideos(array $videoIds): array;

    /** The video is converted; its poster, when one could be taken. */
    public function finish(int $conversionId, ?int $posterId): void;

    public function fail(int $conversionId, VideoFailure $failure, ?string $detail): void;

    /** The conversion goes with its video. An unknown one is no error. */
    public function forgetVideo(int $videoId): void;
}
