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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Zone;

use OpenStudio\CmsBundle\Symfony\Zone\NoCompetingHeaderNotice;
use PHPUnit\Framework\TestCase;

final class NoCompetingHeaderNoticeTest extends TestCase
{
    public function testASymfonyHostHasNoModuleThatDrawsUnderTheHeader(): void
    {
        self::assertNull((new NoCompetingHeaderNotice())->note());
    }
}
