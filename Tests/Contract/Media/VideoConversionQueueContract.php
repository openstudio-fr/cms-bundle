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

use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;

/**
 * The contract of the queue of the conversions of the videos, written once and
 * run with each host: a conversion pushed is converted when the host runs what
 * it keeps, never before, and only the ones pushed.
 */
trait VideoConversionQueueContract
{
    abstract protected function queue(): VideoConversionQueue;

    /** A conversion that waits, as a screen leaves it after the upload. */
    abstract protected function waitingConversion(): int;

    /** What the host does with what the queue kept: the worker consumes, the response is sent, the command ends. */
    abstract protected function runWhatTheHostRuns(): void;

    abstract protected function isConverted(int $conversionId): bool;

    public function testNothingIsConvertedBeforeTheHostRunsIt(): void
    {
        $id = $this->waitingConversion();

        $this->queue()->push($id);

        self::assertFalse($this->isConverted($id));
    }

    public function testAPushedConversionIsConvertedWhenTheHostRunsIt(): void
    {
        $id = $this->waitingConversion();
        $this->queue()->push($id);

        $this->runWhatTheHostRuns();

        self::assertTrue($this->isConverted($id));
    }

    public function testEveryPushedConversionIsConvertedAndOnlyThose(): void
    {
        $first = $this->waitingConversion();
        $second = $this->waitingConversion();
        $notPushed = $this->waitingConversion();

        $this->queue()->push($first);
        $this->queue()->push($second);
        $this->runWhatTheHostRuns();

        self::assertTrue($this->isConverted($first));
        self::assertTrue($this->isConverted($second));
        self::assertFalse($this->isConverted($notPushed));
    }
}
