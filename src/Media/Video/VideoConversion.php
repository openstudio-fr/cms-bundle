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
 * Where the conversion of a video of the media library stands, as the storage
 * keeps it: one per video.
 */
final readonly class VideoConversion
{
    public function __construct(
        public int $id,
        public int $videoId,
        public VideoConversionStatus $status,
        public ?int $posterId = null,
        public ?VideoFailure $failure = null,
        public ?string $detail = null,
    ) {
    }

    /**
     * From the values of a row: a status no version of the product writes
     * reads as failed, a reason it does not know as none.
     */
    public static function stored(int $id, int $videoId, string $status, ?int $posterId, ?string $failure, ?string $detail): self
    {
        return new self(
            $id,
            $videoId,
            VideoConversionStatus::tryFrom($status) ?? VideoConversionStatus::Failed,
            $posterId,
            null === $failure ? null : VideoFailure::tryFrom($failure),
            $detail,
        );
    }
}
