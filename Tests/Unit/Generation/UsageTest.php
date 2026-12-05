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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Usage;
use PHPUnit\Framework\TestCase;

final class UsageTest extends TestCase
{
    public function testEachOfTheFourCountsOfAnAnswerIsAddedToItsOwn(): void
    {
        $answer = new GatewayResponse('', 'model', FinishReason::Completed, 1, 20, 300, 4000, null, 1);

        $usage = (new Usage(10000, 200000, 3000000, 40000000))->plusTokens($answer);

        self::assertSame([10001, 200020, 3000300, 40004000], [$usage->inputTokens, $usage->outputTokens, $usage->cacheReadTokens, $usage->cacheWriteTokens]);
    }
}
