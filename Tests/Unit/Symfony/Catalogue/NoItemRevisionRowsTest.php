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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Catalogue;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemRevisionRows;
use PHPUnit\Framework\TestCase;

/**
 * A Symfony host keeps no version of the document of a catalogue item: every read answers empty (the content editor of a
 * page reads these rows to offer the languages it is written from), every write is a mistake of the caller.
 */
final class NoItemRevisionRowsTest extends TestCase
{
    public function testEveryReadAnswersEmpty(): void
    {
        $rows = new NoItemRevisionRows();
        $key = new ContentKey('content', 7, 'fr_FR');

        self::assertSame([], $rows->revisions($key, null));
        self::assertSame([], $rows->revisions($key, 'draft', 5, 10));
        self::assertNull($rows->find($key, null, 1));
    }

    public function testEveryWriteIsRefusedAsAMistakeOfTheCaller(): void
    {
        $rows = new NoItemRevisionRows();
        $key = new ContentKey('content', 7, 'fr_FR');

        foreach ([
            static fn () => $rows->add($key, new ContentSnapshot('{}', '<p></p>', null), 'draft', null),
            static fn () => $rows->remove($key, 1),
            static fn () => $rows->removeOfItem('content', 7),
        ] as $write) {
            try {
                $write();
                self::fail('A write was accepted.');
            } catch (\LogicException $refused) {
                self::assertStringContainsString('no catalogue items', $refused->getMessage());
            }
        }
    }
}
