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
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page screens (the list and its filters, the settings, the bin, the bulk actions), requested over HTTP through the
 * whole kernel by an administrator: what each shows, what each gesture stores, what is refused. Same pattern as
 * `TagScreenContract`: it asserts on the `data-testid` of the screens and on what the ports hold, selects by XPath, and
 * so plays on Thelia (the layout of its back office) and on a Symfony application (the layout of the bundle).
 */
trait PageScreenContract
{
    private const string PAGES = '/admin/cms/pages';

    /** @var list<int> the pages this test made: a host may hold others, the rows are read among these */
    private array $madePages = [];

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    /** The `Location` header of the last answer. */
    abstract protected function lastLocation(): string;

    /** The body of the last answer. */
    abstract protected function lastBody(): string;

    /** The access of the administrator signed in is cut down to the view of the pages. */
    abstract protected function signInAsViewerOfPages(): void;

    abstract protected function pageRows(): PageRows;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function adminPages(): CmsPageAdminRepository;

    abstract protected function pageTags(): PageTagWriter;

    /** The version the host reads of one script of the screens (`AdminAssets::version()`). */
    abstract protected function scriptVersion(string $path): string;

    /** The locale the screens open in. */
    abstract protected function locale(): string;

    /** @return array{string, string} two locales the site offers, the one the screen opens in first */
    abstract protected function twoLocales(): array;

    public function testTheTreeIsOpenOnASmallSiteAndFoldedWhenTheEditorChoosesIt(): void
    {
        $parent = $this->givenPage('Atelier');
        $child = $this->givenPage('Poterie', $parent);
        $grandchild = $this->givenPage('Tournage', $child);
        $other = $this->givenPage('Boutique');

        self::assertSame([$parent, $child, $grandchild, $other], $this->rowsOf($this->openScreen(self::PAGES)), 'A small site is drawn open, in its order.');

        $folded = $this->openScreen(self::PAGES.'?open=');
        self::assertSame([$parent, $other], $this->rowsOf($folded), 'Folded: the root pages only.');
        self::assertSame(1, $folded->filterXPath(\sprintf('//*[@data-testid="cms-page-fold-%d"]', $parent))->count(), 'The folded branch offers to open.');

        self::assertSame([$parent, $child, $other], $this->rowsOf($this->openScreen(\sprintf('%s?open=%d', self::PAGES, $parent))), 'Opened: the first level of the branch.');
    }

    public function testABranchIsOpenedByItsLink(): void
    {
        $parent = $this->givenPage('Atelier');
        $child = $this->givenPage('Poterie', $parent);
        $this->givenPage('Boutique');

        $screen = $this->openScreen(\sprintf('%s?inside=%d', self::PAGES, $parent));

        self::assertContains($child, $this->rowsOf($screen));
        self::assertNotContains($parent, $this->rowsOf($screen), 'The branch lists what is inside it.');
    }

    public function testTheListIsSearchedByTitle(): void
    {
        $found = $this->givenPage('Contactez-nous');
        $this->givenPage('Boutique');

        $screen = $this->openScreen(self::PAGES.'?q=contact');

        self::assertSame([$found], $this->rowsOf($screen));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-pages-filter-bar"]')->count());
    }

    public function testTheListIsFilteredByTagAndByStatus(): void
    {
        $tag = $this->pageTags()->add('Recette');
        $tagged = $this->givenPage('Gratin', tag: $tag->id);
        $this->givenPage('Soupe');
        $online = $this->givenPage('Quiche', published: true);

        self::assertSame([$tagged], $this->rowsOf($this->openScreen(\sprintf('%s?tag=%d', self::PAGES, $tag->id))));
        self::assertSame([$online], $this->rowsOf($this->openScreen(self::PAGES.'?status[]=published')));
    }

    public function testAFilteredListIsPaginated(): void
    {
        for ($number = 1; $number <= 51; ++$number) {
            $this->givenPage(\sprintf('Fournée %02d', $number));
        }

        $first = $this->openScreen(self::PAGES.'?q=Fourn%C3%A9e');
        self::assertCount(50, $this->rowsOf($first));
        $link = $first->filterXPath('//*[@data-testid="cms-pages-pagination"]//a[normalize-space()="2"]');
        self::assertSame(1, $link->count(), 'A second page is offered.');
        self::assertStringContainsString('page=2', (string) $link->attr('href'));

        $second = $this->openScreen((string) $link->attr('href'));

        self::assertCount(1, $this->rowsOf($second));
    }

    public function testTheListOpensInTheLanguageAskedAndKeepsItInItsLinks(): void
    {
        [, $second] = $this->twoLocales();
        $page = $this->givenPage('Accueil du site');
        $this->pageWriter()->saveDraft($page, $second, new PageDraft(title: 'Site home'));

        $screen = $this->openScreen(\sprintf('%s?edit_locale=%s', self::PAGES, $second));

        $link = $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]//a[contains(@href, "/admin/cms/pages/%1$d")]', $page))->first();
        self::assertSame('Site home', trim($link->text('')));
        self::assertStringContainsString('edit_locale='.$second, (string) $link->attr('href'));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-language-switcher" or @data-testid="bo-language-switcher"]')->count());
    }

    public function testANewPageIsCreatedAndOpened(): void
    {
        $form = $this->openScreen(self::PAGES.'/new')->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[title]'] = 'Nos engagements';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $id = $this->idFromLocation($this->lastLocation());
        self::assertSame('Nos engagements', $this->pageRows()->textsIn($id, $this->locale())->title);
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'The flash says the settings are saved.');
    }

    public function testTheScriptsOfTheSettingsCarryTheVersionOfTheirFiles(): void
    {
        $id = $this->givenPage('Scripts');
        $paths = ['assets/page-address.js', 'assets/media-picker.js', 'assets/page-documents.js', 'assets/page-actions.js'];
        $version = substr(hash('xxh3', implode('', array_map($this->scriptVersion(...), $paths))), 0, 12);

        $screen = $this->openScreen($this->editUrl($id));

        foreach (['page-address.js', 'page-documents.js', 'page-actions.js'] as $script) {
            $source = (string) $screen->filterXPath(\sprintf('//script[contains(@src, "%s")]', $script))->attr('src');
            self::assertStringEndsWith('?v='.$version, $source, $script.' is fetched again when one of the four changes.');
        }
    }

    public function testTheSettingsOpenWithTheTitleOfTheLanguageBeingEdited(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->givenPage('Titre en premier');
        $this->pageWriter()->saveDraft($id, $second, new PageDraft(title: 'Title in second'));

        foreach ([$first => 'Titre en premier', $second => 'Title in second'] as $locale => $title) {
            $form = $this->openScreen(\sprintf('%s?edit_locale=%s', $this->editUrl($id), $locale))->filterXPath('//*[@data-testid="cms-page-save"]')->form();

            self::assertSame($title, $form['cms_page[title]']->getValue(), 'The form holds the texts of the language being edited.');
        }
    }

    public function testAPageWithoutATitleIsRefused(): void
    {
        $form = $this->openScreen(self::PAGES.'/new')->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[title]'] = '   ';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath('//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ")]')->count(), 'The refusal is shown on the field.');
    }

    public function testTheSettingsOfAPageAreSaved(): void
    {
        $id = $this->givenPage('Ancien titre');
        $form = $this->openScreen($this->editUrl($id))->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[title]'] = 'Nouveau titre';
        $form['cms_page[metaTitle]'] = 'Titre de la balise';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $texts = $this->pageRows()->textsIn($id, $this->locale());
        self::assertSame('Nouveau titre', $texts->title);
        self::assertSame('Titre de la balise', $texts->metaTitle);
    }

    public function testASaveInAnotherLanguageLeavesTheFirstOne(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->givenPage('Titre premier');
        $form = $this->openScreen(\sprintf('%s?edit_locale=%s', $this->editUrl($id), $second))->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[title]'] = 'Second title';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame('Second title', $this->pageRows()->textsIn($id, $second)->title);
        self::assertSame('Titre premier', $this->pageRows()->textsIn($id, $first)->title);
        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation(), 'The editor stays in the language being edited.');
    }

    public function testAPageIsPublishedThenTakenOffline(): void
    {
        $id = $this->givenPage('Mentions', content: true);

        $this->post($this->openScreen($this->editUrl($id)), $this->editUrl($id).'/publish');
        self::assertSame(PageStatus::Published, $this->statusOf($id));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count());

        $this->post($this->openScreen($this->editUrl($id)), $this->editUrl($id).'/unpublish');
        self::assertNotSame(PageStatus::Published, $this->statusOf($id));
    }

    public function testAPageIsMovedUpAndDown(): void
    {
        $first = $this->givenPage('Premier');
        $second = $this->givenPage('Second');
        $third = $this->givenPage('Troisième');

        $this->post($this->openScreen(self::PAGES), $this->editUrl($first).'/move/down');
        self::assertSame([$second, $first, $third], $this->rowsOf($this->openScreen(self::PAGES)));

        $this->post($this->openScreen(self::PAGES), $this->editUrl($third).'/move/up');
        self::assertSame([$second, $third, $first], $this->rowsOf($this->openScreen(self::PAGES)));
    }

    public function testAPageDroppedOnAnotherGoesWhereItWasDropped(): void
    {
        $first = $this->givenPage('Premier');
        $second = $this->givenPage('Second');
        $server = $this->scriptRequest($this->openScreen(self::PAGES));

        self::assertSame(200, $this->sendRequest('POST', $this->editUrl($first).'/place', ['target' => $second, 'where' => 'inside'], $server));

        self::assertSame($second, $this->pageRows()->find($first)?->parent, 'The page is now inside the one it was dropped on.');
        self::assertNotSame('', (string) (json_decode($this->lastBody(), true)['url'] ?? ''), 'The answer gives the list to load again.');
        self::assertSame(409, $this->sendRequest('POST', $this->editUrl($second).'/place', ['target' => $first, 'where' => 'inside'], $server), 'A page cannot go inside its own branch.');
    }

    public function testAPageIsDuplicated(): void
    {
        $id = $this->givenPage('Modèle de page');

        $this->post($this->openScreen($this->editUrl($id)), $this->editUrl($id).'/duplicate');

        $copy = $this->idFromLocation($this->lastLocation());
        self::assertNotSame($id, $copy);
        $title = (string) $this->pageRows()->textsIn($copy, $this->locale())->title;
        self::assertStringStartsWith('Modèle de page', $title);
        self::assertNotSame('Modèle de page', trim($title), 'The copy says it is one.');
    }

    public function testAPageIsSetAsHome(): void
    {
        $id = $this->givenPage('Bienvenue');

        $this->post($this->openScreen($this->editUrl($id)), $this->editUrl($id).'/set-as-home');

        self::assertStringContainsString('Home page', $this->openScreen(self::PAGES)->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]', $id))->text(''));
    }

    public function testAPageGoesToTheBinAndComesBack(): void
    {
        $keep = $this->givenPage('Reste');
        $gone = $this->givenPage('Part');

        $this->post($this->openScreen(self::PAGES), $this->editUrl($gone).'/delete');
        self::assertStringContainsString('edit_locale='.$this->locale(), $this->lastLocation(), 'The editor comes back to the list in the language being edited.');
        self::assertSame([$keep], $this->rowsOf($this->openScreen(self::PAGES)), 'The page left the list.');

        $bin = $this->openScreen(self::PAGES.'/trash');
        self::assertStringContainsString('Part', $bin->filterXPath('//body')->text(''));

        $restore = $bin->filterXPath(\sprintf('//form[contains(@action, "/admin/cms/pages/%d/restore")]', $gone))->first();
        self::assertStringContainsString('edit_locale='.$this->locale(), (string) $restore->attr('action'), 'The restore form keeps the language of the bin.');
        $this->post($bin, $this->editUrl($gone).'/restore');
        self::assertEqualsCanonicalizing([$keep, $gone], $this->rowsOf($this->openScreen(self::PAGES)));
    }

    public function testTheBinIsSearched(): void
    {
        $this->givenPage('Contact', deleted: true);
        $this->givenPage('Boutique', deleted: true);

        $bin = $this->openScreen(self::PAGES.'/trash?q=cont')->filterXPath('//body')->text('');

        self::assertStringContainsString('Contact', $bin);
        self::assertStringNotContainsString('Boutique', $bin);
    }

    public function testTheBulkBinAsksForConfirmationThenMovesThePages(): void
    {
        $a = $this->givenPage('Lot A');
        $b = $this->givenPage('Lot B');
        $keep = $this->givenPage('Reste ici');
        $token = $this->bulkToken();

        self::assertSame(200, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'trash', 'pages' => [(string) $a, (string) $b]]));
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="cms-pages-bulk-selected"]')->count());
        self::assertSame(0, $this->binnedAmong([$a, $b]), 'Nothing is in the bin before the confirmation.');

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'trash', 'confirmed' => '1', 'pages' => [(string) $a, (string) $b]]));

        self::assertSame(2, $this->binnedAmong([$a, $b]));
        self::assertSame([$keep], $this->rowsOf($this->openScreen(self::PAGES)));
    }

    public function testTheOtherBulkActionsAreDone(): void
    {
        $tag = $this->pageTags()->add('Lot');
        $a = $this->givenPage('Lot A', content: true);
        $b = $this->givenPage('Lot B', content: true);
        $token = $this->bulkToken();
        $pages = [(string) $a, (string) $b];

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'hide', 'pages' => $pages]));
        self::assertSame(0, $this->pageRows()->find($a)?->visible);
        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'show', 'pages' => $pages]));
        self::assertSame(1, $this->pageRows()->find($b)?->visible);

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'tag', 'set_tag' => (string) $tag->id, 'pages' => $pages]));
        self::assertSame($tag->id, $this->pageRows()->find($a)?->tagId);

        self::assertSame(200, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'publish', 'pages' => $pages]), 'Publishing is asked again.');
        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'publish', 'confirmed' => '1', 'pages' => $pages]));
        self::assertSame(PageStatus::Published, $this->statusOf($a));

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'unpublish', 'pages' => $pages]));
        self::assertNotSame(PageStatus::Published, $this->statusOf($a));
        self::assertNotSame(PageStatus::Published, $this->statusOf($b));
    }

    public function testTheBulkActionsAnswerInTheLanguageOfTheList(): void
    {
        [, $second] = $this->twoLocales();
        $id = $this->givenPage('Lot A');
        $token = $this->bulkToken();
        $url = self::PAGES.'/bulk?edit_locale='.$second;

        self::assertSame(302, $this->sendRequest('POST', $url, ['_token' => $token, 'action' => 'hide', 'pages' => [(string) $id]]));
        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation());

        self::assertSame(200, $this->sendRequest('POST', $url, ['_token' => $token, 'action' => 'trash', 'pages' => [(string) $id]]));
        self::assertStringContainsString('edit_locale='.$second, (string) $this->lastScreen()->filterXPath('//*[@data-testid="cms-pages-bulk-confirm-form"]')->attr('action'), 'The confirmation sends the answer in the same language.');
    }

    public function testABulkActionWithoutAChoiceOrWithoutPagesIsAnsweredByAWarning(): void
    {
        $id = $this->givenPage('Lot A');
        $token = $this->bulkToken();

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'pages' => [(string) $id]]));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count());
        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'hide']));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count());
    }

    public function testAPageThatDoesNotExistAnswers404(): void
    {
        $server = $this->scriptRequest($this->openScreen(self::PAGES));

        self::assertSame(404, $this->sendRequest('GET', self::PAGES.'/999999999'));
        self::assertSame(404, $this->sendRequest('POST', self::PAGES.'/999999999/publish', [], $server));
        self::assertSame(404, $this->sendRequest('POST', self::PAGES.'/999999999/delete', [], $server));
        self::assertSame(404, $this->sendRequest('POST', self::PAGES.'/999999999/restore', [], $server));
        self::assertSame(404, $this->sendRequest('POST', self::PAGES.'/999999999/duplicate', [], $server));
    }

    public function testSeeingThePagesIsNotTheRightToChangeThem(): void
    {
        $id = $this->givenPage('Lecture seule');
        $binned = $this->givenPage('Dans la corbeille', deleted: true);
        $this->signInAsViewerOfPages();

        $list = $this->openScreen(self::PAGES);
        self::assertSame(0, $list->filterXPath(\sprintf('//form[contains(@action, "/admin/cms/pages/%d/visibility")]', $id))->count(), 'No button to publish or hide for who may not publish.');
        $server = $this->scriptRequest($list);

        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/delete', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/duplicate', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/publish', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/move/down', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/unpublish', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/visibility', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/set-as-home', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/remove-ai-mark', [], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/place', ['target' => $id, 'where' => 'after'], $server));
        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($binned).'/restore', [], $server));
        self::assertSame(403, $this->sendRequest('POST', self::PAGES.'/bulk', ['action' => 'trash', 'pages' => [(string) $id], 'confirmed' => '1'], $server));
        self::assertSame(403, $this->sendRequest('POST', self::PAGES.'/new', ['cms_page' => ['title' => 'Refusée']], $server));
        self::assertSame(403, $this->sendRequest('POST', self::PAGES.'/from-type', ['page_type' => 'default', 'title' => 'Refusée'], $server));
        self::assertNotNull($this->adminPages()->findLive($id), 'Nothing was binned.');
    }

    public function testWhoMayOnlyLookAtThePagesSeesNoButtonToWrite(): void
    {
        $parent = $this->givenPage('Seen parent');
        $this->givenPage('Seen child', $parent);
        $this->givenPage('Seen in the bin', deleted: true);
        $write = [
            'the list has a button for a new page' => ['list', '//*[@data-testid="cms-pages-new"]'],
            'the flat list has a selection' => ['filtered', '//*[@data-testid="cms-pages-bulk"]'],
            'a row has a handle to drag' => ['list', '//*[@data-testid="cms-page-drag-'.$parent.'"]'],
            'a row has arrows to move' => ['list', '//form[contains(@action, "/admin/cms/pages/'.$parent.'/move/")]'],
            'a row has a button for the bin' => ['list', '//form[contains(@action, "/admin/cms/pages/'.$parent.'/delete")]'],
            'a page has a button for its pages' => ['section', '//*[@data-testid="cms-pages-section-create"]'],
            'a page has a button for a copy' => ['edit', '//form[contains(@action, "/admin/cms/pages/'.$parent.'/duplicate")]'],
        ];
        $screens = fn (): array => [
            'list' => $this->openScreen(self::PAGES),
            'filtered' => $this->openScreen(self::PAGES.'?q=Seen'),
            'section' => $this->openScreen(\sprintf('%s?inside=%d', self::PAGES, $parent)),
            'edit' => $this->openScreen($this->editUrl($parent)),
        ];

        $asEditor = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertGreaterThan(0, $asEditor[$name]->filterXPath($xpath)->count(), 'An editor sees it: '.$what.'.');
        }

        $this->signInAsViewerOfPages();
        $asViewer = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertSame(0, $asViewer[$name]->filterXPath($xpath)->count(), 'No such thing for a viewer: '.$what.'.');
        }

        foreach (['list', 'filtered', 'section'] as $name) {
            self::assertSame(0, $asViewer[$name]->filterXPath('//form[@method="post"]')->count(), 'No form that writes on the '.$name.' of the pages.');
        }

        self::assertSame(0, $this->openScreen(self::PAGES.'/trash')->filterXPath('//form[@method="post"]')->count(), 'No button to restore for who may not publish.');
    }

    public function testAWriteWithoutTheTokenOfTheScreensIsRefused(): void
    {
        $id = $this->givenPage('Sans jeton');

        self::assertSame(403, $this->sendRequest('POST', $this->editUrl($id).'/delete', [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']));

        self::assertNotNull($this->adminPages()->findLive($id));
    }

    private function givenPage(string $title, int $parent = 0, ?int $tag = null, bool $published = false, bool $content = false, bool $deleted = false): int
    {
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title), new PageForm(parent: $parent, tagId: $tag));

        if ($published || $content) {
            $this->pageWriter()->saveContent($id, $this->locale(), Document::richText(\sprintf('<h1>%s</h1><p>Written for the test.</p>', $title)));
        }

        if ($published) {
            $this->pageWriter()->publish($id, $this->locale());
        }

        if ($deleted) {
            $this->pageWriter()->moveToTrash($id);
        }

        $this->madePages[] = $id;

        return $id;
    }

    private function statusOf(int $id): PageStatus
    {
        $page = $this->adminPages()->findLive($id);
        self::assertInstanceOf(StoredPage::class, $page);

        return $this->adminPages()->statusOf($page, $this->locale());
    }

    private function editUrl(int $id): string
    {
        return \sprintf('%s/%d', self::PAGES, $id);
    }

    /**
     * The ids of the rows of the list, in the order they are drawn.
     *
     * @return list<int>
     */
    private function rowsOf(Crawler $screen): array
    {
        return array_values(array_filter(
            array_map(
                static fn (string $testid): int => (int) substr($testid, \strlen('cms-page-row-')),
                $screen->filterXPath('//*[starts-with(@data-testid, "cms-page-row-")]')->each(static fn (Crawler $row): string => (string) $row->attr('data-testid')),
            ),
            fn (int $id): bool => \in_array($id, $this->madePages, true),
        ));
    }

    private function idFromLocation(string $location): int
    {
        self::assertSame(1, preg_match('#/admin/cms/pages/(\d+)#', $location, $matches), 'The answer leads to a page: '.$location);

        return (int) $matches[1];
    }

    /** Posts the form of the screen that sends to the given path, as the button of the screen does. */
    private function post(Crawler $screen, string $path): int
    {
        $forms = $screen->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => parse_url((string) $form->attr('action'), \PHP_URL_PATH) === $path,
        );

        self::assertGreaterThan(0, $forms->count(), \sprintf('No form of the screen posts to %s.', $path));
        $form = $forms->first()->form();

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    private function bulkToken(): string
    {
        $token = $this->openScreen(self::PAGES.'?q=Lot')->filterXPath('//form[contains(@action, "/admin/cms/pages/bulk")]//input[@name="_token"]');
        self::assertGreaterThan(0, $token->count(), 'The list carries the form of the bulk actions.');

        return (string) $token->first()->attr('value');
    }

    /**
     * What a script of the screens adds to a request of the same site, with the token the layout gives it.
     *
     * @return array<string, string>
     */
    private function scriptRequest(Crawler $screen): array
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $meta->attr('content')];
    }

    /** @param list<int> $pages */
    private function binnedAmong(array $pages): int
    {
        return \count(array_filter($pages, fn (int $id): bool => null !== $this->adminPages()->findDeleted($id)));
    }
}
