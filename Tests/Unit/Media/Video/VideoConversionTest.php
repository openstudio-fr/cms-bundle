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

use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoFailure;
use PHPUnit\Framework\TestCase;

final class VideoConversionTest extends TestCase
{
    public function testARowReadsWithItsStatusAndItsReason(): void
    {
        self::assertEquals(
            new VideoConversion(3, 9, VideoConversionStatus::Failed, 12, VideoFailure::FileMissing, 'gone'),
            VideoConversion::stored(3, 9, 'failed', 12, 'file-missing', 'gone'),
        );
    }

    public function testAStatusNoVersionWritesReadsAsFailedAndAnUnknownReasonAsNone(): void
    {
        $conversion = VideoConversion::stored(3, 9, 'paused', null, 'out-of-coffee', null);

        self::assertSame(VideoConversionStatus::Failed, $conversion->status);
        self::assertNull($conversion->failure);
    }
}
