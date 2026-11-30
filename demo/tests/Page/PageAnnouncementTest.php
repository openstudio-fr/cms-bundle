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

namespace App\Tests\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\PagePublished;
use OpenStudio\CmsBundle\Page\PageTakenOffline;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * A page published or taken offline through the writer of the core is told to the application, once, after the commit,
 * and a listener that fails does not undo it.
 */
final class PageAnnouncementTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testAPublicationIsToldOnceAfterTheCommit(): void
    {
        $page = $this->page();
        $heard = [];
        $this->events()->addListener(PagePublished::class, function (PagePublished $event) use (&$heard, $page): void {
            // Told after the commit: the page is online by then.
            $heard[] = [$event->pageId, $event->locale, $this->online($page)];
        });

        $this->publish($page);

        self::assertSame([[$page, 'fr_FR', true]], $heard);
    }

    public function testAnOfflineIsToldOnceAndOnlyForAPageThatWasOnline(): void
    {
        $page = $this->page();
        $this->publish($page);
        $heard = [];
        $this->events()->addListener(PageTakenOffline::class, static function (PageTakenOffline $event) use (&$heard): void {
            $heard[] = [$event->pageId, $event->locale];
        });

        $this->writer()->unpublish($this->targets()->forPage($page, 'fr_FR'));
        $this->writer()->unpublish($this->targets()->forPage($page, 'fr_FR'));

        self::assertSame([[$page, 'fr_FR']], $heard);
    }

    public function testNothingIsToldWhenThePublicationIsRolledBack(): void
    {
        $page = $this->page();
        $heard = [];
        $this->events()->addListener(PagePublished::class, static function () use (&$heard): void {
            $heard[] = true;
        });

        try {
            self::getContainer()->get('test.'.Transactions::class)->run(function () use ($page): void {
                $this->publish($page);

                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([], $heard);
        self::assertFalse($this->online($page));
    }

    public function testAListenerThatFailsDoesNotUndoThePublication(): void
    {
        $page = $this->page();
        $this->events()->addListener(PagePublished::class, static function (): void {
            throw new \RuntimeException('The CRM is down.');
        });

        $this->publish($page);

        self::assertTrue($this->online($page));
    }

    private function publish(int $page): void
    {
        $target = $this->targets()->forPage($page, 'fr_FR');
        $this->writer()->saveContent($target, Document::richText('<h2>Titre</h2><p>Un texte.</p>'));
        $this->writer()->publish($target);
    }

    private function page(): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, []);

        return (int) $this->connection()->lastInsertId();
    }

    private function online(int $page): bool
    {
        $publishedAt = $this->connection()->fetchOne('SELECT published_at FROM cms_page_content WHERE page_id = ? AND locale = ?', [$page, 'fr_FR']);

        // False when the row does not exist, null when it holds a draft only.
        return false !== $publishedAt && null !== $publishedAt;
    }

    private function writer(): ContentWriter
    {
        $writer = self::getContainer()->get('test.'.ContentWriter::class);
        self::assertInstanceOf(ContentWriter::class, $writer);

        return $writer;
    }

    private function targets(): PageContentTargets
    {
        $targets = self::getContainer()->get('test.'.PageContentTargets::class);
        self::assertInstanceOf(PageContentTargets::class, $targets);

        return $targets;
    }

    private function events(): EventDispatcherInterface
    {
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);

        return $events;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
