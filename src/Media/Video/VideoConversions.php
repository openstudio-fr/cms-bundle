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

use OpenStudio\CmsBundle\Media\Library\MediaRecord;

/**
 * The conversion of the videos of the media library: the row that says where a
 * video stands, and the job that converts it, which the queue of the host runs.
 */
final class VideoConversions
{
    /** @var array<int, VideoConversion|null> read conversions by library image id, null for an id known to have none */
    private array $known = [];

    public function __construct(
        private readonly VideoConversionQueue $queue,
        private readonly VideoConversionRows $rows,
    ) {
    }

    /**
     * Records that the video waits to be converted and queues the job. An
     * earlier row of the same video (a failed conversion replaced by a new
     * file) starts again.
     */
    public function queue(MediaRecord $video): VideoConversion
    {
        $id = $this->rows->queue($video->id);
        $conversion = $this->rows->find($id) ?? throw new \LogicException(\sprintf('The conversion #%d was not stored.', $id));

        $this->known[$video->id] = $conversion;

        $this->queue->push($id);

        return $conversion;
    }

    /**
     * Reads the rows of these videos in one statement, for `of()` to answer
     * from: a page of the library costs one query whatever it holds.
     *
     * @param list<int> $videoIds
     */
    public function load(array $videoIds): void
    {
        $missing = array_values(array_filter($videoIds, fn (int $id): bool => !\array_key_exists($id, $this->known)));

        if ([] === $missing) {
            return;
        }

        foreach ($missing as $id) {
            $this->known[$id] = null;
        }

        foreach ($this->rows->ofVideos($missing) as $videoId => $conversion) {
            $this->known[$videoId] = $conversion;
        }
    }

    public function of(int $videoId): ?VideoConversion
    {
        $this->load([$videoId]);

        return $this->known[$videoId];
    }

    /**
     * Where a video stands: ready when it has no row.
     */
    public function statusOf(int $videoId): VideoConversionStatus
    {
        return $this->of($videoId)->status ?? VideoConversionStatus::Ready;
    }

    /**
     * The row goes with its video. The poster stays: it is an image of the
     * library that a page may have picked by itself.
     */
    public function forget(int $videoId): void
    {
        $this->rows->forgetVideo($videoId);
        unset($this->known[$videoId]);
    }
}
