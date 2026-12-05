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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The drawer that lists the pages behind a number (a tag, a page type, a component), requested over HTTP through the
 * whole kernel: the pages it lists, the one in the bin, the links it carries, what is refused. Same pattern as
 * `PageScreenContract`.
 */
trait LinkedPagesScreenContract
{
    private const string DRAWER = '/admin/cms/linked-pages';

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function pageTags(): PageTagWriter;

    abstract protected function locale(): string;

    /** @return array{string, string} two locales the site offers, the one the screen opens in first */
    abstract protected function twoLocales(): array;

    abstract protected function signInAsViewerOfPages(): void;

    public function testATagListsItsPagesTheBinIncluded(): void
    {
        $tag = $this->pageTags()->add('Linked pages tag');
        $live = $this->linkedPage('Tagged live', tag: $tag->id);
        $binned = $this->linkedPage('Tagged binned', tag: $tag->id);
        $this->linkedPage('Not tagged');
        $this->pageWriter()->moveToTrash($binned);

        $drawer = $this->openScreen(\sprintf('%s/tag?key=%d', self::DRAWER, $tag->id));

        self::assertSame('2', $drawer->filterXPath('//*[@data-testid="cms-linked-pages"]')->attr('data-total'));
        self::assertSame(2, $drawer->filterXPath('//*[@data-testid="cms-linked-page"]')->count());
        self::assertSame('/admin/cms/pages/'.$live, parse_url((string) $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]//a', $live))->attr('href'), \PHP_URL_PATH));
        $row = $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $binned));
        self::assertSame('/admin/cms/pages/trash', parse_url((string) $row->filterXPath('.//a')->attr('href'), \PHP_URL_PATH), 'A page in the bin has no screen: the bin is the link.');
        self::assertSame(1, $row->filterXPath('.//*[@data-testid="cms-linked-page-state"]')->count());
        $list = (string) $drawer->filterXPath('//*[@data-testid="cms-linked-pages-list"]')->attr('href');
        self::assertSame('/admin/cms/pages', parse_url($list, \PHP_URL_PATH));
        self::assertStringContainsString('tag='.$tag->id, $list, 'The link goes to the list of pages filtered on the tag.');
    }

    public function testAPageTypeListsItsPages(): void
    {
        $this->linkedPage('Of the default type');

        $drawer = $this->openScreen(self::DRAWER.'/page-type?key=default');

        self::assertGreaterThan(0, (int) $drawer->filterXPath('//*[@data-testid="cms-linked-pages"]')->attr('data-total'));
        self::assertContains('Of the default type', $drawer->filterXPath('//*[@data-testid="cms-linked-page"]//a')->each(static fn (Crawler $link): string => trim($link->text(''))));
    }

    public function testAComponentListsThePagesThatHoldIt(): void
    {
        $holder = $this->linkedPage('000 Holds the text', content: true);
        $this->linkedPage('000 Holds nothing');

        $drawer = $this->openScreen(\sprintf('%s/component?key=%s', self::DRAWER, RichTextSection::NAME));

        $titles = $drawer->filterXPath('//*[@data-testid="cms-linked-page"]//a')->each(static fn (Crawler $link): string => trim($link->text('')));
        self::assertContains('000 Holds the text', $titles);
        self::assertNotContains('000 Holds nothing', $titles);
        self::assertSame(1, $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $holder))->count());
    }

    public function testTheDrawerOpensInTheLanguageAskedAndKeepsItInItsLinks(): void
    {
        [, $second] = $this->twoLocales();
        $tag = $this->pageTags()->add('Linked pages language');
        $id = $this->linkedPage('Titre premier', tag: $tag->id);

        $drawer = $this->openScreen(\sprintf('%s/tag?key=%d&edit_locale=%s', self::DRAWER, $tag->id, $second));

        self::assertStringContainsString('edit_locale='.$second, (string) $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]//a', $id))->attr('href'));
    }

    public function testAnElementThatDoesNotExistAnswers404(): void
    {
        self::assertSame(404, $this->sendRequest('GET', self::DRAWER.'/tag?key=999999999'));
        self::assertSame(404, $this->sendRequest('GET', self::DRAWER.'/page-type?key=Not%20A%20Code'));
        self::assertSame(404, $this->sendRequest('GET', self::DRAWER.'/media?key=999999999'));
        self::assertSame(404, $this->sendRequest('GET', self::DRAWER.'/unknown?key=1'), 'A kind that is none.');
    }

    public function testAProfileThatMayNotSeeThePagesIsRefused(): void
    {
        $tag = $this->pageTags()->add('Linked pages rights');
        $this->signInAsViewerOfPages();

        self::assertSame(200, $this->sendRequest('GET', \sprintf('%s/tag?key=%d', self::DRAWER, $tag->id)), 'The right of the pages is the right of the drawer of a tag.');
        self::assertSame(403, $this->sendRequest('GET', self::DRAWER.'/media?key=1'), 'The drawer of a media asks the right of the media.');
    }

    private function linkedPage(string $title, ?int $tag = null, bool $content = false): int
    {
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title), new PageForm(tagId: $tag));

        if ($content) {
            $this->pageWriter()->saveContent($id, $this->locale(), Document::richText('<h1>'.$title.'</h1><p>Written for the test.</p>'));
        }

        return $id;
    }
}
