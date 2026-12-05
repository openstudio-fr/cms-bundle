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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Page;

use OpenStudio\CmsBundle\Page\PagePublished;
use OpenStudio\CmsBundle\Page\PageTakenOffline;
use OpenStudio\CmsBundle\Symfony\Page\EventPageAnnouncer;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class EventPageAnnouncerTest extends TestCase
{
    public function testAPublicationIsDispatchedWithThePageAndTheLanguageAndNotAsAnOffline(): void
    {
        $events = new EventDispatcher();
        $heard = [];
        $events->addListener(PagePublished::class, static function (PagePublished $event) use (&$heard): void {
            $heard[] = ['published', $event->pageId, $event->locale];
        });
        $events->addListener(PageTakenOffline::class, static function (PageTakenOffline $event) use (&$heard): void {
            $heard[] = ['offline', $event->pageId, $event->locale];
        });

        (new EventPageAnnouncer($events, new LineLogger()))->published(7, 'fr_FR');

        self::assertSame([['published', 7, 'fr_FR']], $heard);
    }

    public function testAnOfflineIsDispatchedWithThePageAndTheLanguageAndNotAsAPublication(): void
    {
        $events = new EventDispatcher();
        $heard = [];
        $events->addListener(PagePublished::class, static function () use (&$heard): void {
            $heard[] = 'published';
        });
        $events->addListener(PageTakenOffline::class, static function (PageTakenOffline $event) use (&$heard): void {
            $heard[] = ['offline', $event->pageId, $event->locale];
        });

        (new EventPageAnnouncer($events, new LineLogger()))->takenOffline(7, 'en_US');

        self::assertSame([['offline', 7, 'en_US']], $heard);
    }

    public function testAListenerThatFailsIsSaidInTheLogAndDoesNotStopTheCaller(): void
    {
        $events = new EventDispatcher();
        $events->addListener(PagePublished::class, static function (): void {
            throw new \RuntimeException('The CRM is down.');
        });
        $events->addListener(PageTakenOffline::class, static function (): void {
            throw new \RuntimeException('The cache is down.');
        });
        $logger = new LineLogger();
        $announcer = new EventPageAnnouncer($events, $logger);

        $announcer->published(7, 'fr_FR');
        $announcer->takenOffline(7, 'fr_FR');

        self::assertCount(2, $logger->lines);
        self::assertStringContainsString('The CRM is down.', $logger->lines[0]);
        self::assertStringContainsString('The cache is down.', $logger->lines[1]);
    }
}
