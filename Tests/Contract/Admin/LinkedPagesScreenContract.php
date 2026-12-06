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
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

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

    /**
     * A post that carries files, as the script of the media screen sends them.
     *
     * @param array<string, mixed>  $parameters
     * @param list<UploadedFile>    $files
     * @param array<string, string> $server
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files, array $server): int;

    abstract protected function lastBody(): string;

    public function testAnImageListsThePagesThatUseItFromTheMediaScreen(): void
    {
        $image = $this->libraryImage('linked-pages-image.jpg');
        $other = $this->libraryImage('linked-pages-other.jpg');
        $user = $this->pageShowing($image, 'Shows the image');
        $otherUser = $this->pageShowing($other, 'Shows the other image');
        $this->linkedPage('Shows no image');

        $screen = $this->openScreen('/admin/cms/media');
        $button = $screen->filterXPath(\sprintf('//*[@data-testid="cms-media-usage-open-%d"]', $image));

        self::assertSame(1, $button->count(), 'The number of the card is a button.');
        self::assertStringContainsString('1', $button->text(''));

        $drawer = $this->openScreen((string) $button->attr('data-url'));

        self::assertSame('1', $drawer->filterXPath('//*[@data-testid="cms-linked-pages"]')->attr('data-total'));
        self::assertSame(1, $drawer->filterXPath('//*[@data-testid="cms-linked-page"]')->count());
        self::assertSame(1, $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $user))->count(), 'The page that shows the image.');
        self::assertSame(0, $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $otherUser))->count(), 'Not the page of another image.');
        self::assertSame('/admin/cms/pages/'.$user, parse_url((string) $drawer->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]//a', $user))->attr('href'), \PHP_URL_PATH));

        $drawerOfTheOther = $this->openScreen((string) $screen->filterXPath(\sprintf('//*[@data-testid="cms-media-usage-open-%d"]', $other))->attr('data-url'));
        self::assertSame(1, $drawerOfTheOther->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $otherUser))->count(), 'Each image opens its own drawer.');
        self::assertSame(0, $drawerOfTheOther->filterXPath(\sprintf('//*[@data-testid="cms-linked-page"][@data-id="%d"]', $user))->count());
    }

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

    /** Sends a picture to the media screen, as its script does, and gives the number the library keeps it by. */
    private function libraryImage(string $name): int
    {
        $meta = $this->openScreen('/admin/cms/pages')->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');
        $token = (string) $meta->attr('content');

        $this->sendFiles('/admin/cms/media', ['_token' => $token], [MediaFiles::raster('jpeg', name: $name)], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token]);
        $answer = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertCount(1, $answer['stored'], 'The library stores the picture.');

        return (int) $answer['stored'][0]['id'];
    }

    private function pageShowing(int $image, string $title): int
    {
        $id = $this->linkedPage($title);
        $this->pageWriter()->saveContent($id, $this->locale(), Document::richText(\sprintf('<img src="/image-library/%d/full/800,600/0/default.jpg" alt="">', $image)));

        return $id;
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
