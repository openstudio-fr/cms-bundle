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

use App\Tests\Support\RecordingLogger;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\PagePublished;
use OpenStudio\CmsBundle\Page\PageTakenOffline;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The page writer of the core on a Symfony application, on the DBAL ports: a page is created, its content saved,
 * published, taken offline, moved to the bin and restored, the activity log written, the application told and the
 * shared cache dropped once each unit has committed.
 */
final class PageWriterTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection()->executeStatement('DELETE FROM cms_page');
        $this->connection()->executeStatement('DELETE FROM cms_address');
        RecordingLogger::$lines = [];
        $this->purger()->purged = [];
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push(Request::create('/admin/cms/pages'));
    }

    public function testAPageIsCreatedWrittenPublishedTakenOfflineBinnedAndRestored(): void
    {
        $writer = $this->writer();
        $announced = [];
        $this->events()->addListener(PagePublished::class, static function (PagePublished $event) use (&$announced): void {
            $announced[] = ['published', $event->pageId, $event->locale];
        });
        $this->events()->addListener(PageTakenOffline::class, static function (PageTakenOffline $event) use (&$announced): void {
            $announced[] = ['offline', $event->pageId, $event->locale];
        });

        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));

        self::assertGreaterThan(0, $page);
        self::assertSame(['CREATE'], $this->actions(), 'One line of the log, once the creation committed.');
        self::assertSame([], $this->purger()->purged, 'A new page was served nowhere: nothing to drop.');
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cms_page_content WHERE page_id = ? AND locale = ?', [$page, 'fr_FR']), 'The content row says the page exists in the language.');
        self::assertSame('atelier', $this->addresses()->current($page, 'fr_FR'), 'The address was written by the unit of the creation.');
        self::assertSame('Atelier', $this->connection()->fetchOne('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'fr_FR']));

        $writer->saveContent($page, 'fr_FR', Document::richText('<h2>Atelier</h2><p>Un texte.</p>'));
        self::assertNotNull($this->contentColumn($page, 'draft_html'), 'The draft is stored.');
        self::assertNull($this->contentColumn($page, 'published_at'));
        self::assertSame([], $announced);

        $this->purger()->purged = [];
        $writer->publish($page, 'fr_FR');
        self::assertNotNull($this->contentColumn($page, 'published_at'));
        self::assertStringContainsString('Un texte.', (string) $this->contentColumn($page, 'published_html'));
        self::assertSame([['published', $page, 'fr_FR']], $announced);
        self::assertContains(CacheTags::page($page), $this->purger()->purged, 'The shared cache dropped the page once published.');
        self::assertSame(1, $this->revisions($page), 'A revision of the publication.');

        $writer->unpublish($page, 'fr_FR');
        self::assertNull($this->contentColumn($page, 'published_at'));
        self::assertSame([['published', $page, 'fr_FR'], ['offline', $page, 'fr_FR']], $announced);

        $this->forget();
        $writer->moveToTrash($page);
        self::assertNotNull($this->connection()->fetchOne('SELECT deleted_at FROM cms_page WHERE id = ?', [$page]));
        self::assertNull($this->addresses()->current($page, 'fr_FR'), 'The address went with the page, in the same unit.');
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertSame(['DELETE'], $this->actions());

        $this->forget();
        $writer->restore($page, 'fr_FR');
        self::assertNull($this->connection()->fetchOne('SELECT deleted_at FROM cms_page WHERE id = ?', [$page]));
        self::assertSame('atelier', $this->addresses()->current($page, 'fr_FR'), 'The address is given back.');
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertSame(['RESTORE'], $this->actions());
    }

    public function testASavedPageIsChangedAndTheSharedCacheDropsIt(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $this->forget();

        $writer->saveDraft($page, 'fr_FR', new PageDraft(title: 'Atelier agrandi'), new PageForm(visible: 0));

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT visible FROM cms_page WHERE id = ?', [$page]), 'The settings are written.');
        self::assertSame('Atelier agrandi', $this->connection()->fetchOne('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'fr_FR']));
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertSame(['UPDATE'], $this->actions());
    }

    public function testASaveThatChangesNothingTheVisitorSeesDropsThePageAloneFromTheCache(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $other = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Autre'));
        $this->forget();

        $writer->saveDraft($page, 'fr_FR', new PageDraft(title: 'Atelier'), new PageForm(metaTitle: 'Un atelier de quartier'));

        self::assertSame('Un atelier de quartier', $this->connection()->fetchOne('SELECT meta_title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'fr_FR']));
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertNotContains(CacheTags::page($other), $this->purger()->purged);
        self::assertSame(['UPDATE'], $this->actions());
    }

    public function testAPageComesOutOfTheBinInTheLanguageOfTheEditorWhateverItsContentHolds(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $writer->moveToTrash($page);

        $writer->restore($page, 'en_US');

        self::assertSame('atelier', $this->addresses()->current($page, 'fr_FR'), 'The language of its content.');
        self::assertNotNull($this->addresses()->current($page, 'en_US'), 'The language of the editor.');
    }

    public function testRenamingTheAddressOfAPageDropsTheWholeBranchFromTheCache(): void
    {
        $writer = $this->writer();
        $parent = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Parent'));
        $child = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Enfant'), new PageForm(parent: $parent));
        self::assertSame('parent/enfant', $this->addresses()->current($child, 'fr_FR'));
        $this->forget();

        $writer->saveDraft($parent, 'fr_FR', new PageDraft(title: 'Parent', slug: 'nouveau'));

        self::assertSame('nouveau/enfant', $this->addresses()->current($child, 'fr_FR'), 'The page under it follows, in the same unit.');
        self::assertEqualsCanonicalizing([CacheTags::page($parent), CacheTags::page($child)], array_values(array_intersect($this->purger()->purged, [CacheTags::page($parent), CacheTags::page($child)])));
    }

    public function testTheSearchEngineTextsAreWrittenOnlyWhereThePageHoldsNone(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $this->forget();

        self::assertSame(['meta_title'], $writer->saveSeo($page, 'fr_FR', ['meta_title' => 'Un atelier']));
        self::assertSame('Un atelier', $this->connection()->fetchOne('SELECT meta_title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'fr_FR']));
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertSame(['UPDATE'], $this->actions());

        $this->forget();
        self::assertSame([], $writer->saveSeo($page, 'fr_FR', ['meta_title' => 'Un autre']));
        self::assertSame('Un atelier', $this->connection()->fetchOne('SELECT meta_title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'fr_FR']));
        self::assertSame([], $this->actions());
    }

    public function testTheHeaderOfATranslationIsWrittenWhereThePageHoldsNone(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $this->forget();

        $outcome = $writer->saveTranslatedHeader($page, 'en_US', new PageHeader(title: 'Workshop', chapo: '<p>Hello</p>'));

        self::assertSame(['title', 'chapo'], $outcome->written);
        self::assertSame('Workshop', $this->connection()->fetchOne('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'en_US']));
        self::assertSame('workshop', $this->addresses()->current($page, 'en_US'), 'A language written in gets its address.');
        self::assertContains(CacheTags::page($page), $this->purger()->purged);
        self::assertSame(['UPDATE'], $this->actions());

        $this->forget();
        $again = $writer->saveTranslatedHeader($page, 'en_US', new PageHeader(title: 'Another'));

        self::assertSame([], $again->written, 'What an editor wrote is never replaced.');
        self::assertSame('Workshop', $this->connection()->fetchOne('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?', [$page, 'en_US']));
        self::assertSame([], $this->actions());
    }

    public function testNothingIsToldOrLoggedBeforeTheUnitThatHoldsTheGestureCommits(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $other = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Autre'));
        $writer->moveToTrash($other);
        $gestures = [
            'save' => static fn () => $writer->saveDraft($page, 'fr_FR', new PageDraft(title: 'Atelier agrandi')),
            'seo' => static fn () => $writer->saveSeo($page, 'fr_FR', ['meta_title' => 'Un atelier']),
            'header' => static fn () => $writer->saveTranslatedHeader($page, 'en_US', new PageHeader(title: 'Workshop')),
            'bin' => static fn () => $writer->moveToTrash($page),
            'restore' => static fn () => $writer->restore($other, 'fr_FR'),
        ];

        foreach ($gestures as $name => $gesture) {
            $this->forget();

            try {
                $this->transactions()->run(static function () use ($gesture): void {
                    $gesture();

                    throw new \RuntimeException('rolled back');
                });
            } catch (\RuntimeException) {
            }

            self::assertSame([], $this->actions(), 'The log of "'.$name.'" waits for the commit.');
            self::assertSame([], $this->purger()->purged, 'So does the cache of "'.$name.'".');
        }
    }

    public function testTheScreensLinkToThePathOfThePage(): void
    {
        $page = $this->writer()->saveDraft(null, 'fr_FR', new PageDraft(title: 'Atelier'));
        $repository = self::getContainer()->get('test.'.CmsPageAdminRepository::class);
        self::assertInstanceOf(CmsPageAdminRepository::class, $repository);
        $stored = $repository->findOutOfTheBin($page) ?? self::fail('The page is read again by its id.');

        self::assertSame('/atelier', $repository->addressOf($stored, 'fr_FR'));
        self::assertSame('', $repository->addressOf($stored, 'en_US'), 'No route answers a page that has no address.');
    }

    public function testNothingIsWrittenToldOrLoggedWhenTheUnitIsRolledBack(): void
    {
        $writer = $this->writer();
        $page = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Annulée'));
        $writer->saveContent($page, 'fr_FR', Document::richText('<h2>Annulée</h2><p>Un texte.</p>'));
        $heard = [];
        $this->events()->addListener(PagePublished::class, static function () use (&$heard): void {
            $heard[] = true;
        });
        RecordingLogger::$lines = [];
        $this->purger()->purged = [];

        try {
            $transactions = self::getContainer()->get('test.'.Transactions::class);
            self::assertInstanceOf(Transactions::class, $transactions);
            $transactions->run(static function () use ($writer, $page): void {
                $writer->publish($page, 'fr_FR');

                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }

        self::assertNull($this->contentColumn($page, 'published_at'));
        self::assertSame([], $heard);
        self::assertSame([], $this->logged(), 'The log waits for the commit.');
        self::assertSame([], $this->purger()->purged, 'So does the cache.');
    }

    public function testAnotherPageIsNotTouchedByTheGesturesOfThisOne(): void
    {
        $writer = $this->writer();
        $first = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Première'));
        $second = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Seconde'));
        $writer->saveContent($second, 'fr_FR', Document::richText('<h2>Seconde</h2><p>Un texte.</p>'));
        $writer->publish($second, 'fr_FR');

        $writer->moveToTrash($first);

        self::assertNull($this->connection()->fetchOne('SELECT deleted_at FROM cms_page WHERE id = ?', [$second]));
        self::assertNotNull($this->contentColumn($second, 'published_at'));
        self::assertSame('seconde', $this->addresses()->current($second, 'fr_FR'));
    }

    private function forget(): void
    {
        RecordingLogger::$lines = [];
        $this->purger()->purged = [];
    }

    private function transactions(): Transactions
    {
        $transactions = self::getContainer()->get('test.'.Transactions::class);
        self::assertInstanceOf(Transactions::class, $transactions);

        return $transactions;
    }

    /**
     * @return list<string> the actions of the activity log, in order
     */
    private function actions(): array
    {
        return array_map(static fn (array $line): string => (string) $line['context']['action'], $this->logged());
    }

    /**
     * @return list<array{level: string, message: string, context: array<string, mixed>}>
     */
    private function logged(): array
    {
        return array_values(array_filter(RecordingLogger::$lines, static fn (array $line): bool => isset($line['context']['action'])));
    }

    private function contentColumn(int $page, string $column): mixed
    {
        $value = $this->connection()->fetchOne('SELECT '.$column.' FROM cms_page_content WHERE page_id = ? AND locale = ?', [$page, 'fr_FR']);

        return false === $value ? null : $value;
    }

    private function revisions(int $page): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM cms_page_revision WHERE page_id = ?', [$page]);
    }

    private function writer(): CmsPageWriter
    {
        $writer = self::getContainer()->get('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);

        return $writer;
    }

    private function addresses(): PageAddresses
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        return $addresses;
    }

    private function purger(): RecordingCachePurger
    {
        $purger = self::getContainer()->get(RecordingCachePurger::class);
        self::assertInstanceOf(RecordingCachePurger::class, $purger);

        return $purger;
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
