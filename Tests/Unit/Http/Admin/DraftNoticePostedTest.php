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

namespace OpenStudio\CmsBundle\Tests\Unit\Http\Admin;

use OpenStudio\CmsBundle\Http\Admin\DraftNotice;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DraftNoticePostedTest extends TestCase
{
    public function testARequestThatPostedNoVersionReadsAVersionNoDraftHolds(): void
    {
        $posted = DraftNotice::posted(new Request());

        // A draft never saved is at version 0, and versions only go up: no draft is at a negative one.
        self::assertLessThan(0, $posted);
        self::assertSame($posted, DraftNotice::posted(new Request(request: ['draft_version' => 'abc'])));
    }

    public function testTheVersionPostedIsRead(): void
    {
        self::assertSame(0, DraftNotice::posted(new Request(request: ['draft_version' => '0'])));
        self::assertSame(12, DraftNotice::posted(new Request(request: ['draft_version' => '12'])));
    }
}
