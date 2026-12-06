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
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Document\PageDocument;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\File\UploadedFile;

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

    /** The access of the administrator signed in: the pages and their publication, changed but never moved to the bin. */
    abstract protected function signInAsEditorOfPagesWhoMayNotDelete(): void;

    /** The access of the administrator signed in: the pages changed, their publication only looked at. */
    abstract protected function signInAsEditorOfPagesWhoMayNotPublish(): void;

    /** The page was created at this instant (`Y-m-d H:i:s`), in the host's time zone. */
    abstract protected function datePageCreation(int $page, string $at): void;

    /** The page was last changed at this instant: the change of its contents is put far back, so this is the latest. */
    abstract protected function datePageLastChange(int $page, string $at): void;

    /** The page went to the bin at this instant. */
    abstract protected function datePageDeletion(int $page, string $at): void;

    /** An administrator the screens call "<first name> <last name>"; returns the number the pages keep them by. */
    abstract protected function givenAnAccountNamed(string $firstName, string $lastName): int;

    /** The page is recorded as last changed by this account. */
    abstract protected function pageLastChangedBy(int $page, int $account): void;

    /** The account is gone: the pages still carry its number. */
    abstract protected function removeTheAccount(int $account): void;

    abstract protected function pageTypeWriter(): PageTypeWriter;

    abstract protected function settingStore(): SettingStore;

    /** The access of the administrator signed in: the pages changed, the media only looked at (no file added). */
    abstract protected function signInAsEditorOfPagesWhoMayNotAddMedia(): void;

    /**
     * An administrator who may look at the pages and change them, and nothing else, is signed in; returns the number the
     * pages keep that account by (what `updatedBy` holds once they changed a page).
     */
    abstract protected function signInAsEditorOfPages(): int;

    abstract protected function pageContentRows(): PageContentRows;

    /**
     * A post of a form that carries files in its own fields, as the browser sends it (`cms_page[imageUpload]`).
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $files
     */
    abstract protected function sendFormWithFiles(string $url, array $parameters, array $files): int;

    /**
     * The files a screen of the page documents posts (the same hook as `PageDocumentScreenContract`).
     *
     * @param array<string, mixed>  $parameters
     * @param list<UploadedFile>    $files
     * @param array<string, string> $server
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files, array $server): int;

    /** @return list<PageDocument> the documents of the page in the language, in their order */
    abstract protected function documentsOf(int $pageId, string $locale): array;

    /** Whether the file a document holds is on the disk of the host. */
    abstract protected function documentFileExists(PageDocument $document): bool;

    /**
     * A text of the catalogue of the screens, in the language the screens speak (the language of the administrator's
     * session or request, which is not always the language of the pages being edited).
     *
     * @param array<string, int|string> $parameters
     */
    abstract protected function say(string $message, array $parameters = []): string;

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

    public function testTheTreeOpensItselfAtFortyLivePagesAndNoMoreAboveThem(): void
    {
        $limit = PageFilters::OPEN_EVERYTHING_UNDER;
        $held = $this->adminPages()->countLive();

        if ($held + 2 > $limit) {
            self::markTestSkipped(\sprintf('this host holds %d live pages, too many to count up to %d from nothing', $held, $limit));
        }

        $parent = $this->givenPage('Ouverte parent');
        $child = $this->givenPage('Ouverte enfant', $parent);

        for ($count = $held + 2; $count < $limit; ++$count) {
            $this->givenPage(\sprintf('Remplissage %02d', $count));
        }

        self::assertSame($limit, $this->adminPages()->countLive());
        self::assertContains($child, $this->rowsOf($this->openScreen(self::PAGES)), 'At the limit the site is shown whole.');

        $this->givenPage('Remplissage de trop');

        self::assertSame($limit + 1, $this->adminPages()->countLive());
        $above = $this->rowsOf($this->openScreen(self::PAGES));
        self::assertContains($parent, $above);
        self::assertNotContains($child, $above, 'Above the limit the branch stays folded until the editor opens it.');
    }

    public function testASearchResultNamesThePagesItSitsUnder(): void
    {
        $grandparent = $this->givenPage('Aïeule');
        $parent = $this->givenPage('Mère', $grandparent);
        $needle = $this->givenPage('Aiguille', $parent);

        $screen = $this->openScreen(self::PAGES.'?q=Aiguille');

        self::assertSame([$needle], $this->rowsOf($screen));
        $ancestors = $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-ancestors-%d"]', $needle));
        self::assertSame(1, $ancestors->count(), 'The result names the pages above it.');
        self::assertSame(['Aïeule', 'Mère'], $ancestors->filterXPath('.//a')->each(static fn (Crawler $link): string => trim($link->text(''))), 'From the top of the tree down.');

        $tree = $this->openScreen(self::PAGES);
        self::assertSame(0, $tree->filterXPath(\sprintf('//*[@data-testid="cms-page-ancestors-%d"]', $needle))->count(), 'The tree is indented: nothing to name.');
    }

    public function testTheListKeepsTheVisiblePagesOrTheHiddenOnesAsAsked(): void
    {
        $shown = $this->givenPage('Affichée');
        $hidden = $this->givenPage('Masquée', visible: false);

        self::assertSame([$shown], $this->rowsOf($this->openScreen(self::PAGES.'?visibility=online')));
        self::assertSame([$hidden], $this->rowsOf($this->openScreen(self::PAGES.'?visibility=offline')));
        self::assertEqualsCanonicalizing([$shown, $hidden], $this->rowsOf($this->openScreen(self::PAGES)));
    }

    public function testTheSelectionIsOfferedOnTheFlatListOnlyAndLandsBackOnIt(): void
    {
        $page = $this->givenPage('Lot visible');

        $tree = $this->openScreen(self::PAGES);
        self::assertContains($page, $this->rowsOf($tree));
        self::assertSame(0, $tree->filterXPath('//*[@data-testid="cms-pages-bulk"]')->count(), 'No box on the tree: a folded branch would go to the bin unseen.');
        self::assertSame(0, $tree->filterXPath('//input[@name="pages[]"]')->count());

        $flat = $this->openScreen(self::PAGES.'?q=Lot&sort=title');
        $box = $flat->filterXPath(\sprintf('//*[@data-testid="cms-page-select-%d"]', $page));
        self::assertSame(1, $box->count(), 'The flat list has a box on each row.');
        self::assertSame('cms-pages-bulk', $box->attr('form'));

        $form = $flat->filterXPath('//form[@id="cms-pages-bulk"]');
        parse_str((string) parse_url((string) $form->attr('action'), \PHP_URL_QUERY), $query);
        self::assertSame('Lot', $query['q'] ?? null, 'The form carries the filters of the list.');
        self::assertSame('title', $query['sort'] ?? null);

        $token = (string) $form->filterXPath('.//input[@name="_token"]')->attr('value');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $token, 'action' => 'hide', 'pages' => [(string) $page]]));

        parse_str((string) parse_url($this->lastLocation(), \PHP_URL_QUERY), $back);
        self::assertSame('Lot', $back['q'] ?? null, 'Back on the list the selection was made on.');
        self::assertSame('title', $back['sort'] ?? null);
    }

    public function testABulkTagReplacesTheOneEachPageHadAndNoTagTakesItOff(): void
    {
        $news = $this->pageTags()->add('Lot nouvelles');
        $events = $this->pageTags()->add('Lot événements');
        $first = $this->givenPage('Lot premier');
        $second = $this->givenPage('Lot second', tag: $events->id);
        $token = $this->bulkToken();

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'tag', 'set_tag' => (string) $news->id, 'pages' => [(string) $first, (string) $second]]));

        self::assertSame($news->id, $this->pageRows()->find($first)?->tagId);
        self::assertSame($news->id, $this->pageRows()->find($second)?->tagId, 'The tag is set, the former one replaced.');

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'tag', 'set_tag' => 'none', 'pages' => [(string) $first]]));

        self::assertNull($this->pageRows()->find($first)?->tagId, 'No tag takes it off.');
        self::assertSame($news->id, $this->pageRows()->find($second)?->tagId, 'A page not selected keeps its tag.');
    }

    public function testTheBulkBinCountsThePagesUnderTheSelectionOnce(): void
    {
        $parent = $this->givenPage('Lot parent');
        $child = $this->givenPage('Lot enfant', $parent);
        $grandchild = $this->givenPage('Lot petit-enfant', $child);
        $alone = $this->givenPage('Lot seul');
        $token = $this->bulkToken();
        $selection = [(string) $parent, (string) $child, (string) $alone];

        self::assertSame(200, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'trash', 'pages' => $selection]));
        $screen = $this->lastScreen();

        self::assertSame(0, $this->binnedAmong([$parent, $child, $grandchild, $alone]), 'Asking writes nothing.');
        self::assertSame(
            ['4', '3', '1'],
            $this->numbersIn($screen->filterXPath('//*[@data-testid="cms-pages-bulk-total"]')->text('')),
            'Four pages go: the three selected and one under them, the child counted once.',
        );
        self::assertSame(3, $screen->filterXPath('//*[@data-testid="cms-pages-bulk-selected"]/li')->count());
        self::assertSame(['Lot petit-enfant'], $screen->filterXPath('//*[@data-testid="cms-pages-bulk-inside"]/li')->each(static fn (Crawler $item): string => trim($item->text(''))));

        $confirm = $screen->filterXPath('//*[@data-testid="cms-pages-bulk-confirm-form"]');
        self::assertSame(1, $confirm->count());
        $form = $confirm->form();
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(4, $this->binnedAmong([$parent, $child, $grandchild, $alone]));
    }

    public function testTheBulkPublicationNamesWhatWillBeRefusedThenReportsPageByPage(): void
    {
        $ready = $this->givenPage('Lot prête', content: true);
        $empty = $this->givenPage('Lot vide');
        $token = $this->bulkToken();

        self::assertSame(200, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'publish', 'pages' => [(string) $ready, (string) $empty]]));
        $screen = $this->lastScreen();

        self::assertNotSame(PageStatus::Published, $this->statusOf($ready), 'Asking publishes nothing.');
        self::assertSame(['Lot prête'], $screen->filterXPath('//*[@data-testid="cms-pages-bulk-ready"]/li')->each(static fn (Crawler $item): string => trim($item->text(''))));
        $refused = $screen->filterXPath('//*[@data-testid="cms-pages-bulk-refused"]/li');
        self::assertSame(1, $refused->count());
        self::assertStringContainsString('Lot vide', $refused->text(''));
        $reason = trim(str_replace('Lot vide', '', $refused->text('')));
        self::assertNotSame('', $reason, 'The refusal gives its reason.');

        $form = $screen->filterXPath('//*[@data-testid="cms-pages-bulk-confirm-form"]')->form();
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(PageStatus::Published, $this->statusOf($ready));
        self::assertNotSame(PageStatus::Published, $this->statusOf($empty));

        $alerts = $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->each(static fn (Crawler $alert): string => $alert->text(''));
        self::assertGreaterThan(1, \count($alerts), 'One message for the page published, one for the page refused.');
        $naming = array_values(array_filter($alerts, static fn (string $text): bool => str_contains($text, 'Lot vide')));
        self::assertCount(1, $naming, 'The refused page is named.');
        self::assertStringContainsString($reason, $naming[0], 'With the reason the confirmation gave.');
    }

    public function testTheTitleBandOfAPageIsSavedAndShownAgain(): void
    {
        $id = $this->givenPage('Bandeau');
        $checked = '//input[@name="cms_page[titleBand]" and @checked]';

        $screen = $this->openScreen($this->editUrl($id));
        self::assertSame('1', $screen->filterXPath($checked)->attr('value'), 'A page shows the band until told otherwise.');

        $form = $screen->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[titleBand]'] = '0';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(0, $this->pageRows()->find($id)?->titleBand);
        self::assertSame('0', $this->openScreen($this->editUrl($id))->filterXPath($checked)->attr('value'), 'The settings show the choice again.');
    }

    public function testAnEditorHidesThenShowsAPageByTheButtonOfTheList(): void
    {
        $id = $this->givenPage('Cachée puis remise');
        self::assertSame(1, $this->pageRows()->find($id)?->visible);

        $this->post($this->openScreen(self::PAGES), $this->editUrl($id).'/visibility');
        self::assertSame(0, $this->pageRows()->find($id)?->visible, 'The first press hides the page.');

        $this->post($this->openScreen(self::PAGES), $this->editUrl($id).'/visibility');
        self::assertSame(1, $this->pageRows()->find($id)?->visible, 'The second puts it back.');
    }

    public function testBinningAPageByTheScreenBinsEveryPageUnderIt(): void
    {
        $parent = $this->givenPage('Branche haute');
        $child = $this->givenPage('Branche milieu', $parent);
        $grandchild = $this->givenPage('Branche basse', $child);
        $other = $this->givenPage('Autre branche');

        $this->post($this->openScreen(self::PAGES), $this->editUrl($parent).'/delete');

        self::assertSame(3, $this->binnedAmong([$parent, $child, $grandchild]), 'The page and every page under it, however deep.');
        self::assertSame(0, $this->binnedAmong([$other]));
        self::assertSame([$other], $this->rowsOf($this->openScreen(self::PAGES)));
    }

    public function testTheListKeepsThePagesOfATagAndOfATypeAndTheRowsKeepThem(): void
    {
        $news = $this->pageTags()->add('Filter news');
        $this->pageTypeWriter()->add('filter-recipe');
        $this->pageTypeWriter()->describe('filter-recipe', $this->locale(), 'Filter recipe', null, null);
        $taggedRecipe = $this->givenPage('Screenfilter soup', tag: $news->id, type: 'filter-recipe');
        $taggedPlain = $this->givenPage('Screenfilter news', tag: $news->id);
        $untaggedRecipe = $this->givenPage('Screenfilter stew', type: 'filter-recipe');
        $untaggedPlain = $this->givenPage('Screenfilter about');

        $screen = $this->openScreen(\sprintf('%s?tag=%d&type=filter-recipe', self::PAGES, $news->id));

        self::assertSame([$taggedRecipe], $this->rowsOf($screen), 'Both filters on: the pages of the tag and of the type.');
        self::assertSame((string) $news->id, $screen->filterXPath('//select[@id="cms-pages-tag"]/option[@selected]')->attr('value'), 'The tag select shows the tag kept.');
        self::assertSame('filter-recipe', $screen->filterXPath('//select[@id="cms-pages-type"]/option[@selected]')->attr('value'), 'The type select shows the type kept.');
        self::assertSame(1, $screen->filterXPath('//label[@for="cms-pages-tag"]')->count(), 'The tag select has its label.');
        self::assertSame(1, $screen->filterXPath('//label[@for="cms-pages-type"]')->count(), 'The type select has its label.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-pages-flat-list"]')->count(), 'The result line says the tree is off.');
        $chips = $this->chipsOf($screen);
        self::assertArrayHasKey($this->say('Tag: %name%', ['%name%' => 'Filter news']), $chips);
        self::assertArrayHasKey($this->say('Type: %name%', ['%name%' => 'Filter recipe']), $chips);

        parse_str((string) parse_url($chips[$this->say('Tag: %name%', ['%name%' => 'Filter news'])], \PHP_URL_QUERY), $withoutTag);
        self::assertArrayNotHasKey('tag', $withoutTag, 'Removing the chip of the tag removes the tag.');
        self::assertSame('filter-recipe', $withoutTag['type'] ?? null, 'And keeps the type.');

        self::assertSame([$taggedRecipe, $untaggedRecipe], $this->rowsOf($this->openScreen(self::PAGES.'?type=filter-recipe')), 'The type alone keeps its pages, tagged or not.');
        self::assertSame([$untaggedPlain, $taggedPlain], $this->rowsOf($this->openScreen(self::PAGES.'?type=default')), 'The default type keeps the pages of no other type.');

        $row = $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]', $taggedRecipe));
        $actions = $row->filterXPath('.//form')->each(static fn (Crawler $form): string => (string) $form->attr('action'));
        self::assertNotEmpty($actions, 'The row has actions.');

        foreach ($actions as $action) {
            parse_str((string) parse_url($action, \PHP_URL_QUERY), $query);
            self::assertSame((string) $news->id, $query['tag'] ?? null, $action.' drops the tag.');
            self::assertSame('filter-recipe', $query['type'] ?? null, $action.' drops the type.');
        }
    }

    public function testThePagesWithoutATagHaveTheirChip(): void
    {
        $news = $this->pageTags()->add('Filter news');
        $tagged = $this->givenPage('Untagged tagged', tag: $news->id);
        $untagged = $this->givenPage('Untagged plain');

        $screen = $this->openScreen(self::PAGES.'?tag=none');

        self::assertSame([$untagged], $this->rowsOf($screen));
        self::assertNotContains($tagged, $this->rowsOf($screen));
        self::assertSame('none', $screen->filterXPath('//select[@id="cms-pages-tag"]/option[@selected]')->attr('value'));
        self::assertArrayHasKey($this->say('Without a tag'), $this->chipsOf($screen));
    }

    public function testThePeriodAndTheAuthorsAreOfferedAndNamedInChips(): void
    {
        $jeanne = $this->givenAnAccountNamed('Jeanne', 'Martin');
        $gone = $this->givenAnAccountNamed('Gone', 'Away');
        $before = $this->givenPage('Screenperiod before');
        $first = $this->givenPage('Screenperiod first');
        $kept = $this->givenPage('Screenperiod kept');
        $last = $this->givenPage('Screenperiod last');
        $after = $this->givenPage('Screenperiod after');
        $other = $this->givenPage('Screenperiod other');

        foreach ([[$before, '2026-01-31 23:59:59'], [$first, '2026-02-01 00:00:00'], [$kept, '2026-02-03 12:00:00'], [$last, '2026-02-10 23:59:59'], [$after, '2026-02-11 00:00:00'], [$other, '2026-02-03 12:00:00']] as [$page, $at]) {
            $this->datePageCreation($page, $at);
            $this->pageLastChangedBy($page, $page === $other ? $gone : $jeanne);
        }

        $this->removeTheAccount($gone);

        $screen = $this->openScreen(self::PAGES.'?date=created&from=2026-02-01&to=2026-02-10');

        self::assertSame([$first, $kept, $last, $other], $this->rowsOf($screen), 'The two days are kept whole, the days around them are not.');
        self::assertSame('created', $screen->filterXPath('//select[@id="cms-pages-date"]/option[@selected]')->attr('value'));
        self::assertSame('2026-02-01', $screen->filterXPath('//input[@id="cms-pages-from"]')->attr('value'));
        self::assertSame('2026-02-10', $screen->filterXPath('//input[@id="cms-pages-to"]')->attr('value'));

        $screen = $this->openScreen(\sprintf('%s?date=created&from=2026-02-01&to=2026-02-10&author=%d', self::PAGES, $jeanne));

        self::assertSame([$first, $kept, $last], $this->rowsOf($screen), 'The period and the author together.');
        self::assertSame((string) $jeanne, $screen->filterXPath('//select[@id="cms-pages-author"]/option[@selected]')->attr('value'));

        foreach (['date', 'from', 'to', 'author'] as $control) {
            self::assertSame(1, $screen->filterXPath(\sprintf('//label[@for="cms-pages-%s"]', $control))->count(), \sprintf('The %s control has its label.', $control));
        }

        $options = $screen->filterXPath('//select[@id="cms-pages-author"]/option')->each(static fn (Crawler $option): string => trim($option->text('')));
        self::assertContains('Jeanne Martin', $options, 'The menu names the accounts.');
        self::assertContains($this->say('Deleted account #%id%', ['%id%' => (string) $gone]), $options, 'An account deleted since is named by its number.');

        $chips = $this->chipsOf($screen);
        $period = $this->say('%date%: %period%', ['%date%' => $this->say('Creation date'), '%period%' => $this->say('from %from% to %to%', ['%from%' => '01/02/2026', '%to%' => '10/02/2026'])]);
        self::assertArrayHasKey($period, $chips, 'A chip names the period.');
        self::assertArrayHasKey($this->say('Last changed by %name%', ['%name%' => 'Jeanne Martin']), $chips, 'A chip names the author.');

        parse_str((string) parse_url($chips[$this->say('Last changed by %name%', ['%name%' => 'Jeanne Martin'])], \PHP_URL_QUERY), $withoutAuthor);
        self::assertArrayNotHasKey('author', $withoutAuthor);
        self::assertSame(['created', '2026-02-01', '2026-02-10'], [$withoutAuthor['date'] ?? null, $withoutAuthor['from'] ?? null, $withoutAuthor['to'] ?? null], 'Removing one chip keeps the other.');

        $goneScreen = $this->openScreen(\sprintf('%s?author=%d', self::PAGES, $gone));

        self::assertSame([$other], $this->rowsOf($goneScreen), 'A deleted account still filters its pages.');
        self::assertArrayHasKey($this->say('Last changed by %name%', ['%name%' => $this->say('Deleted account #%id%', ['%id%' => (string) $gone])]), $this->chipsOf($goneScreen));
    }

    public function testTheHeadersSortAndReverseAndTheChipGivesTheTreeBack(): void
    {
        $beta = $this->givenPage('Headercase Beta');
        $alpha = $this->givenPage('Headercase Alpha');
        $gamma = $this->givenPage('Headercase Gamma');
        $this->datePageLastChange($beta, '2026-04-01 10:00:00');
        $this->datePageLastChange($alpha, '2026-02-01 10:00:00');
        $this->datePageLastChange($gamma, '2026-03-01 10:00:00');

        $tree = $this->openScreen(self::PAGES.'?q=Headercase');
        self::assertSame(0, $tree->filterXPath('//th[@aria-sort]')->count(), 'The tree is sorted by nothing.');
        self::assertSame(['q' => 'Headercase', 'sort' => 'title'], $this->stateOf((string) $tree->filterXPath('//*[@data-testid="cms-pages-sort-title"]')->attr('href')));
        self::assertSame(['q' => 'Headercase', 'sort' => 'modified'], $this->stateOf((string) $tree->filterXPath('//*[@data-testid="cms-pages-sort-modified"]')->attr('href')));

        $byTitle = $this->openScreen(self::PAGES.'?q=Headercase&sort=title');
        self::assertSame([$alpha, $beta, $gamma], $this->rowsOf($byTitle), 'A to Z.');
        self::assertSame('ascending', $byTitle->filterXPath('//th[@aria-sort]')->attr('aria-sort'));
        self::assertSame(1, $byTitle->filterXPath('//th[@aria-sort]//*[@data-testid="cms-pages-sort-title"]')->count(), 'The title header says it sorts the list.');
        self::assertSame(['dir' => 'desc', 'q' => 'Headercase', 'sort' => 'title'], $this->stateOf((string) $byTitle->filterXPath('//*[@data-testid="cms-pages-sort-title"]')->attr('href')), 'A second click reverses the order.');
        self::assertSame(['dir' => 'desc', 'q' => 'Headercase', 'sort' => 'title'], $this->stateOf((string) $byTitle->filterXPath('//*[@data-testid="cms-pages-sort-reverse"]')->attr('href')));
        self::assertSame('title', $byTitle->filterXPath('//select[@id="cms-pages-sort"]/option[@selected]')->attr('value'), 'The select shows the sort.');
        self::assertSame(1, $byTitle->filterXPath('//*[@data-testid="cms-pages-flat-list"]')->count(), 'A sort makes the list flat.');

        $chip = $byTitle->filterXPath('//*[@data-testid="cms-pages-sort-chip"]');
        self::assertSame(1, $chip->count(), 'The sort has its chip.');
        self::assertStringContainsString($this->say('Sorted by title, A to Z'), $chip->text(''));
        self::assertSame(['q' => 'Headercase'], $this->stateOf((string) $chip->attr('href')), 'Removing the chip gives the tree back.');

        $reversed = $this->openScreen(self::PAGES.'?q=Headercase&sort=title&dir=desc');
        self::assertSame([$gamma, $beta, $alpha], $this->rowsOf($reversed), 'Z to A.');
        self::assertSame('descending', $reversed->filterXPath('//th[@aria-sort]')->attr('aria-sort'));
        self::assertStringContainsString($this->say('Sorted by title, Z to A'), $reversed->filterXPath('//*[@data-testid="cms-pages-sort-chip"]')->text(''));

        $byDate = $this->openScreen(self::PAGES.'?q=Headercase&sort=modified');
        self::assertSame([$beta, $gamma, $alpha], $this->rowsOf($byDate), 'A date starts from the latest.');
        self::assertSame('descending', $byDate->filterXPath('//th[@aria-sort]')->attr('aria-sort'));
        self::assertSame(['dir' => 'asc', 'q' => 'Headercase', 'sort' => 'modified'], $this->stateOf((string) $byDate->filterXPath('//*[@data-testid="cms-pages-sort-modified"]')->attr('href')));
        self::assertSame(['q' => 'Headercase', 'sort' => 'title'], $this->stateOf((string) $byDate->filterXPath('//*[@data-testid="cms-pages-sort-title"]')->attr('href')), 'Another header starts its own order.');
        self::assertSame([$alpha, $gamma, $beta], $this->rowsOf($this->openScreen(self::PAGES.'?q=Headercase&sort=modified&dir=asc')), 'Oldest first.');
    }

    public function testTheRowActionsKeepTheSortAndComeBackToIt(): void
    {
        $page = $this->givenPage('Rowsortcase page');
        $screen = $this->openScreen(self::PAGES.'?q=Rowsortcase&sort=title&dir=desc');
        $row = $screen->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]', $page));
        self::assertSame(1, $row->count());

        $actions = $row->filterXPath('.//form')->each(static fn (Crawler $form): string => (string) $form->attr('action'));
        self::assertNotEmpty($actions, 'The row has actions.');

        foreach ($actions as $action) {
            parse_str((string) parse_url($action, \PHP_URL_QUERY), $query);
            self::assertSame('title', $query['sort'] ?? null, $action.' drops the sort.');
            self::assertSame('desc', $query['dir'] ?? null, $action.' drops the direction.');
        }

        $this->post($screen, $this->editUrl($page).'/visibility');

        parse_str((string) parse_url($this->lastLocation(), \PHP_URL_QUERY), $back);
        self::assertSame('title', $back['sort'] ?? null, 'Hiding a page comes back to the sorted list.');
        self::assertSame('desc', $back['dir'] ?? null);

        $link = $row->filterXPath(\sprintf('.//a[contains(@href, "/admin/cms/pages/%d?") and not(contains(@href, "/content"))]', $page))->first();
        self::assertSame(1, $link->count(), 'The row links to the settings of its page.');
        parse_str((string) parse_url((string) $link->attr('href'), \PHP_URL_QUERY), $edit);
        parse_str((string) ($edit['return'] ?? ''), $return);
        ksort($return);
        self::assertSame(['dir' => 'desc', 'q' => 'Rowsortcase', 'sort' => 'title'], $return, 'The settings lead back to the sorted list.');
    }

    public function testTheBulkBinTakesTheRightToDeletePages(): void
    {
        $page = $this->givenPage('Lot gardée');
        $this->signInAsEditorOfPagesWhoMayNotDelete();
        $token = $this->bulkToken();

        self::assertSame(403, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'trash', 'confirmed' => '1', 'pages' => [(string) $page]]));
        self::assertSame(0, $this->binnedAmong([$page]), 'Nothing went to the bin.');

        self::assertSame(302, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => 'hide', 'pages' => [(string) $page]]), 'Hiding takes the right to publish, not the right to delete.');
    }

    public function testWhatShowsOnTheSiteTakesTheRightToPublish(): void
    {
        $page = $this->givenPage('Lot écrite', published: true);
        $this->signInAsEditorOfPagesWhoMayNotPublish();

        $menu = $this->openScreen(self::PAGES.'?q=Lot')->filterXPath('//select[@id="cms-pages-bulk-action"]/option')->each(static fn (Crawler $option): string => (string) $option->attr('value'));
        self::assertSame([], array_values(array_intersect(['show', 'hide', 'publish', 'unpublish'], $menu)), 'What the profile may not do is not offered.');
        self::assertNotContains('trash', $menu, 'The bin takes the right to delete, which this profile has not.');
        $token = $this->bulkToken();

        foreach (['show', 'hide', 'publish', 'unpublish'] as $action) {
            self::assertSame(403, $this->sendRequest('POST', self::PAGES.'/bulk', ['_token' => $token, 'action' => $action, 'confirmed' => '1', 'pages' => [(string) $page]]), $action);
        }

        self::assertSame(1, $this->pageRows()->find($page)?->visible);
        self::assertSame(PageStatus::Published, $this->statusOf($page), 'Still online.');
    }

    public function testEachRowOfTheBinShowsTheTitleTheDayOfTheDeletionTheTimeLeftAndWhetherItComesBack(): void
    {
        // Not the default: a screen that counted from a retention of its own would show other days left.
        $this->settingStore()->set(CmsSettings::TRASH_RETENTION_DAYS, '40');
        $retention = 40;

        $parent = $this->givenPage('Bin screen parent');
        $child = $this->givenPage('Bin screen child', $parent);
        $lone = $this->givenPage('Bin screen lone');
        $soon = $this->givenPage('Bin screen soon');
        $overdue = $this->givenPage('Bin screen overdue');

        foreach ([$soon, $overdue, $parent, $lone] as $page) {
            $this->pageWriter()->moveToTrash($page);
        }

        $deleted = new \DateTimeImmutable('-3 days');
        $this->datePageDeletion($lone, $deleted->format('Y-m-d H:i:s'));
        $this->datePageDeletion($soon, (new \DateTimeImmutable(\sprintf('-%d days', $retention - 5)))->format('Y-m-d H:i:s'));
        $this->datePageDeletion($overdue, (new \DateTimeImmutable(\sprintf('-%d days', $retention + 10)))->format('Y-m-d H:i:s'));

        $screen = $this->openScreen(self::PAGES.'/trash');
        $rows = $this->binRowsOf($screen);

        self::assertSame(
            [$deleted->format('d/m/Y H:i'), (string) ($retention - 3)],
            [$rows['Bin screen lone']['cells'][1], preg_replace('/\D/', '', $rows['Bin screen lone']['cells'][2])],
            'The day of the deletion, and the days left of the retention.',
        );
        self::assertSame((string) ($retention - 35), preg_replace('/\D/', '', $rows['Bin screen soon']['cells'][2]));
        self::assertSame(['text-muted', 'text-warning-emphasis', 'text-danger-emphasis'], [
            $rows['Bin screen lone']['color'],
            $rows['Bin screen soon']['color'],
            $rows['Bin screen overdue']['color'],
        ], 'The time left is muted, a warning in the last week, and urgent when the next clean-up takes the page.');
        self::assertSame(1, $rows['Bin screen lone']['restore']->count(), 'A page binned alone comes back by its own button.');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/restore', $lone), (string) $rows['Bin screen lone']['restore']->attr('action'));
        self::assertSame(0, $rows['Bin screen child']['restore']->count(), 'A page binned with its parent comes back with it.');
        self::assertSame(1, $rows['Bin screen parent']['restore']->count());
        self::assertSame(
            (string) $this->adminPages()->countLive(),
            trim($screen->filterXPath('//*[@data-testid="cms-trash-back"]//*[contains(concat(" ", normalize-space(@class), " "), " badge ")]')->text('')),
            'The way back says how many pages are on the site.',
        );
    }

    public function testAPageCannotComeBackUnderAParentThatIsStillInTheBin(): void
    {
        $parent = $this->givenPage('Parent en corbeille');
        $child = $this->givenPage('Enfant seul', $parent);
        $this->pageWriter()->moveToTrash($parent);
        $bin = $this->openScreen(self::PAGES.'/trash');
        self::assertSame(0, $bin->filterXPath(\sprintf('//form[contains(@action, "/admin/cms/pages/%d/restore")]', $child))->count(), 'The bin offers no button for it.');

        self::assertSame(400, $this->sendRequest('POST', $this->editUrl($child).'/restore', [], $this->scriptRequest($bin)), 'A restore posted all the same is refused.');

        self::assertStringContainsString('Restore the parent page first', $this->lastBody(), 'With the message of the screen.');
        self::assertNotNull($this->adminPages()->findDeleted($child), 'The page is still in the bin.');
    }

    public function testTheScreenOfANewPageStartsFromTheTypeAndTheParentAskedAndFromNothingElse(): void
    {
        $this->givenTheRecipeType();
        $parent = $this->givenPage('Parent offert');
        $model = $this->pageWriter()->createModel(self::RECIPE, $this->locale(), 'Modèle refusé comme parent');
        $values = fn (string $query): array => $this->openScreen(self::PAGES.'/new'.$query)->filterXPath('//*[@data-testid="cms-page-save"]')->form()->getPhpValues()['cms_page'];

        $under = $values('?page_type='.self::RECIPE.'&parent='.$parent);
        self::assertSame([self::RECIPE, (string) $parent, '', '1'], [$under['pageType'], $under['parent'], $under['title'], $under['visible']]);

        self::assertSame('0', $values('?parent='.$model)['parent'], 'A model holds no page.');
        self::assertSame('0', $values('?parent=999999')['parent'], 'A page that is not there neither.');
        self::assertSame('default', $values('?page_type=no-such-type')['pageType'], 'A type the site lacks starts the default one.');
        self::assertSame('default', $values('')['pageType']);
    }

    public function testEveryValueOfTheFormIsSavedOnAnExistingPageAndShownAgain(): void
    {
        $this->givenTheRecipeType();
        $image = $this->givenAnImageInTheLibrary('settings-page.jpg');
        $sharedImage = $this->givenAnImageInTheLibrary('settings-shared.jpg');
        $tag = $this->pageTags()->add('Atelier');
        $parent = $this->givenPage('Un parent');
        $page = $this->givenPage('Page à régler');

        // The fields offered are the ones of the type the page holds: the type changes first.
        $form = $this->openScreen($this->editUrl($page))->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $form['cms_page[pageType]'] = self::RECIPE;
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(self::RECIPE, $this->pageRows()->find($page)?->pageType);

        $form = $this->openScreen($this->editUrl($page))->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $this->fillTheSettings($form, $parent, $tag->id, $image, $sharedImage);
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $stored = $this->pageRows()->find($page);
        $texts = $this->pageRows()->textsIn($page, $this->locale());
        self::assertNotNull($stored);
        self::assertSame(
            [$parent, self::RECIPE, $tag->id, $image, 0, 0, '2031-05-01 10:00:00', '2032-05-01 10:00:00', '{"servings":6}'],
            [$stored->parent, $stored->pageType, $stored->tagId, $stored->imageId, $stored->visible, $stored->titleBand, $stored->publishAt?->format('Y-m-d H:i:s'), $stored->unpublishAt?->format('Y-m-d H:i:s'), $stored->fields],
        );
        self::assertSame(
            ['Page réglée', 'atelier/poterie', '<p>Le chapeau</p>', '<p>La description</p>', 'Titre de la balise', 'Description de la balise', 'Titre partagé', 'Description partagée', $sharedImage, 'summary', 'https://example.com/atelier', 1, 1, '{"tip":"Servir chaud."}'],
            [$texts->title, $texts->fixedUrl, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle, $texts->ogDescription, $texts->ogImageId, $texts->twitterCard, $texts->canonical, $texts->noindex, $texts->nofollow, $texts->translatedFields],
        );

        $values = $this->openScreen($this->editUrl($page))->filterXPath('//*[@data-testid="cms-page-save"]')->form()->getPhpValues()['cms_page'];
        $expected = [
            'title' => 'Page réglée', 'chapo' => '<p>Le chapeau</p>', 'description' => '<p>La description</p>', 'parent' => (string) $parent,
            'pageType' => self::RECIPE, 'tag' => (string) $tag->id, 'image' => (string) $image, 'ogImage' => (string) $sharedImage,
            'visible' => '0', 'titleBand' => '0', 'publishAt' => '2031-05-01T10:00', 'unpublishAt' => '2032-05-01T10:00',
            'metaTitle' => 'Titre de la balise', 'metaDescription' => 'Description de la balise', 'ogTitle' => 'Titre partagé',
            'ogDescription' => 'Description partagée', 'twitterCard' => 'summary', 'canonical' => 'https://example.com/atelier', 'noindex' => '1', 'nofollow' => '1',
        ];
        $shown = array_intersect_key($values, $expected);
        ksort($expected);
        ksort($shown);
        self::assertSame($expected, $shown, 'The form shows again every value it saved.');
        self::assertSame(['servings' => '6', 'tip' => 'Servir chaud.'], $values['fields']);
        self::assertSame('atelier/poterie', $values['fixedUrl']);
    }

    public function testAnImageOfTheLibraryChosenInTheFormIsKeptAsTheImageOfThePage(): void
    {
        $page = $this->givenPage('Image choisie');
        $armchair = $this->givenAnImageInTheLibrary('armchair-chosen.jpg');
        $table = $this->givenAnImageInTheLibrary('table-chosen.jpg');

        self::assertSame($armchair, $this->saveTheImageOf($page, (string) $armchair));
        self::assertSame($table, $this->saveTheImageOf($page, (string) $table), 'Another choice replaces the first.');
        self::assertNull($this->saveTheImageOf($page, ''), 'Removed, the page has no image.');
        self::assertNull($this->saveTheImageOf($page, '999999999'), 'An image the library does not hold is no image of a page.');
    }

    public function testWithoutTheRightToAddMediaTheFormSendsNoFile(): void
    {
        $page = $this->givenPage('Sans envoi');
        $imageField = '//input[@name="cms_page[image]"]';
        $asEditor = $this->openScreen($this->editUrl($page));
        self::assertSame(1, $asEditor->filterXPath($imageField.'[@data-cms-image-upload]')->count(), 'Who may add media is offered the upload.');
        self::assertSame(1, $asEditor->filterXPath('//input[@type="file"][contains(@name, "imageUpload")]')->count());

        $this->signInAsEditorOfPagesWhoMayNotAddMedia();
        $screen = $this->openScreen($this->editUrl($page));

        self::assertSame(1, $screen->filterXPath($imageField)->count());
        self::assertNull($screen->filterXPath($imageField)->attr('data-cms-image-upload'), 'No address to send a file to.');
        self::assertSame(0, $screen->filterXPath('//input[@type="file"][contains(@name, "imageUpload")]')->count(), 'No file field.');
    }

    public function testAnImageSentWithThePageFormBecomesTheImageOfThePage(): void
    {
        $page = $this->givenPage('Avec envoi');
        $form = $this->openScreen($this->editUrl($page))->filterXPath('//*[@data-testid="cms-page-save"]')->form();

        self::assertSame(302, $this->sendFormWithFiles($form->getUri(), $form->getPhpValues(), ['cms_page' => ['imageUpload' => MediaFiles::raster('png', name: 'sent-with-the-page.png')]]));

        $image = $this->pageRows()->find($page)?->imageId;
        self::assertNotNull($image, 'The page keeps the image sent with it.');
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
        self::assertSame(200, $this->sendRequest('GET', '/admin/cms/media/picker?id='.$image, [], $server));
        self::assertSame([$image], array_column(json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items'], 'id'), 'It is in the library.');
    }

    public function testSavingAndPublishingAModelSavesItAndPublishesNothing(): void
    {
        $this->givenTheRecipeType();
        $model = $this->pageWriter()->createModel(self::RECIPE, $this->locale(), 'Modèle à enregistrer');
        $form = $this->openScreen($this->editUrl($model))->filterXPath('//*[@data-testid="cms-page-save"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), [...$form->getPhpValues(), 'save_and_publish' => '1']));

        $alerts = $this->followTheRedirect()->filterXPath('//*[@role="alert"]');
        self::assertSame(0, $alerts->filterXPath('self::*[contains(concat(" ", normalize-space(@class), " "), " alert-danger ")]')->count(), 'A model is never published: nothing was tried, so nothing was refused.');
        self::assertSame(1, $alerts->count(), 'Only the settings are saved.');
        self::assertNotSame(PageStatus::Published, $this->statusOf($model), 'The model is not online.');
        self::assertSame(0, $this->pageRows()->find($model)?->visible);
    }

    public function testADuplicateKeepsTheContentOfEachLanguageTheTagAndGetsCopiesOfTheFiles(): void
    {
        [$first, $second] = $this->twoLocales();
        $tag = $this->pageTags()->add('Copy tag');
        $source = $this->givenPage('Copy source', tag: $tag->id, content: true);
        $this->pageWriter()->saveDraft($source, $second, new PageDraft(title: 'Copy source in the second language'));
        $this->pageWriter()->saveContent($source, $second, Document::richText('<h1>Second</h1><p>Second language marker.</p>'));
        $this->givenADocumentOn($source, 'Copy notes.txt');
        self::assertCount(1, $this->documentsOf($source, $this->locale()), 'The source holds its document.');

        $this->post($this->openScreen($this->editUrl($source)), $this->editUrl($source).'/duplicate');

        $copy = $this->idFromLocation($this->lastLocation());
        self::assertNotSame($source, $copy);
        $this->madePages[] = $copy;
        self::assertSame($tag->id, $this->pageRows()->find($copy)?->tagId, 'The copy keeps the tag.');

        $live = fn (int $id): StoredPage => $this->adminPages()->findLive($id) ?? throw new \LogicException('No live page #'.$id);
        self::assertStringContainsString('Written for the test.', (string) $this->adminPages()->draftHtml($live($copy), $first), 'The content of the first language.');
        self::assertSame($this->adminPages()->draftHtml($live($source), $first), $this->adminPages()->draftHtml($live($copy), $first));
        self::assertStringContainsString('Second language marker.', (string) $this->adminPages()->draftHtml($live($copy), $second), 'The content of the second language.');
        self::assertStringStartsWith('Copy source in the second language', (string) $this->pageRows()->textsIn($copy, $second)->title);
        self::assertSame('Copy source', substr((string) $this->pageRows()->textsIn($copy, $first)->title, 0, 11), 'The texts of the first language.');

        $original = $this->documentsOf($source, $this->locale());
        $copied = $this->documentsOf($copy, $this->locale());
        self::assertCount(1, $copied, 'The documents of the page are copied.');
        self::assertSame($original[0]->title, $copied[0]->title);
        self::assertNotSame($original[0]->file, $copied[0]->file, 'A copy owns its file.');
        self::assertTrue($this->documentFileExists($copied[0]));
        self::assertTrue($this->documentFileExists($original[0]), 'The source keeps its own.');
    }

    public function testAnEditorTakesTheMarkOffAReviewedPageAndSignsIt(): void
    {
        $id = $this->givenPage('Page relue', content: true);
        $mark = '{"model":"test"}';
        self::assertSame(0, $this->openScreen($this->editUrl($id))->filterXPath('//*[@data-testid="cms-page-remove-ai-mark"]')->count(), 'A page written by hand offers no mark to remove.');
        $this->pageContentRows()->replaceDraftProvenance($id, $this->locale(), $mark);
        $this->pageWriter()->publish($id, $this->locale());
        self::assertSame([$mark, $mark], [$this->pageContentRows()->find($id, $this->locale())?->draftProvenance, $this->pageContentRows()->find($id, $this->locale())?->publishedProvenance]);
        $editor = $this->signInAsEditorOfPages();
        self::assertNotSame($editor, $this->pageRows()->find($id)?->updatedBy);

        $screen = $this->openScreen($this->editUrl($id));
        $button = $screen->filterXPath('//*[@data-testid="cms-page-remove-ai-mark"]');
        self::assertSame(1, $button->count(), 'The mark is offered for removal.');
        $form = $button->form();
        self::assertStringEndsWith('/remove-ai-mark', (string) parse_url($form->getUri(), \PHP_URL_PATH));

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $content = $this->pageContentRows()->find($id, $this->locale());
        self::assertNull($content?->draftProvenance, 'The draft is no longer marked.');
        self::assertNull($content?->publishedProvenance, 'Nor what is online.');
        self::assertSame($editor, $this->pageRows()->find($id)?->updatedBy, 'The page is signed by the editor who reviewed it.');
        self::assertSame(0, $this->openScreen($this->editUrl($id))->filterXPath('//*[@data-testid="cms-page-remove-ai-mark"]')->count(), 'Nothing left to remove, no button.');
    }

    private const string RECIPE = 'settings-recipe';

    private function givenTheRecipeType(): void
    {
        $this->pageTypeWriter()->add(self::RECIPE);
        $this->pageTypeWriter()->saveField(self::RECIPE, null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $this->pageTypeWriter()->saveField(self::RECIPE, null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
    }

    private function fillTheSettings(Form $form, int $parent, int $tag, int $image, int $sharedImage): void
    {
        $form['cms_page[title]'] = 'Page réglée';
        $form['cms_page[fixedUrl]'] = '/Atelier/Poterie/';
        $form['cms_page[chapo]'] = '<p>Le chapeau</p>';
        $form['cms_page[description]'] = '<p>La description</p>';
        $form['cms_page[parent]'] = (string) $parent;
        $form['cms_page[pageType]'] = self::RECIPE;
        $form['cms_page[tag]'] = (string) $tag;
        $form['cms_page[image]'] = (string) $image;
        $form['cms_page[ogImage]'] = (string) $sharedImage;
        $form['cms_page[visible]'] = '0';
        $form['cms_page[titleBand]'] = '0';
        $form['cms_page[publishAt]'] = '2031-05-01T10:00';
        $form['cms_page[unpublishAt]'] = '2032-05-01T10:00';
        $form['cms_page[metaTitle]'] = 'Titre de la balise';
        $form['cms_page[metaDescription]'] = 'Description de la balise';
        $form['cms_page[ogTitle]'] = 'Titre partagé';
        $form['cms_page[ogDescription]'] = 'Description partagée';
        $form['cms_page[twitterCard]'] = 'summary';
        $form['cms_page[canonical]'] = 'https://example.com/atelier';
        $form['cms_page[noindex]'] = '1';
        $form['cms_page[nofollow]'] = '1';
        $form['cms_page[fields][servings]'] = '6';
        $form['cms_page[fields][tip]'] = 'Servir chaud.';
    }

    /** Sends a picture to the media screen, as its script does, and gives the number the library keeps it by. */
    private function givenAnImageInTheLibrary(string $name): int
    {
        $server = $this->scriptRequest($this->openScreen(self::PAGES));

        $this->sendFiles('/admin/cms/media', ['_token' => $server['HTTP_X_CSRF_TOKEN']], [MediaFiles::raster('jpeg', name: $name)], [...$server, 'HTTP_ACCEPT' => 'application/json']);
        $answer = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertCount(1, $answer['stored'], 'The library stores the picture.');

        return (int) $answer['stored'][0]['id'];
    }

    /** Posts the settings of the page with the image field set as given, and gives the image the page keeps. */
    private function saveTheImageOf(int $page, string $imageId): ?int
    {
        $form = $this->openScreen($this->editUrl($page))->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $values = $form->getPhpValues();
        $values['cms_page']['image'] = $imageId;

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $values));

        return $this->pageRows()->find($page)?->imageId;
    }

    /** Sends a text file to the documents tab of the page, as its form does. */
    private function givenADocumentOn(int $page, string $name): void
    {
        $token = $this->scriptRequest($this->openScreen($this->editUrl($page)))['HTTP_X_CSRF_TOKEN'];
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, "Notes\n");

        $this->sendFiles($this->editUrl($page).'/documents', ['_token' => $token], [new UploadedFile($path, $name, null, \UPLOAD_ERR_OK, true)], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function givenPage(string $title, int $parent = 0, ?int $tag = null, bool $published = false, bool $content = false, bool $deleted = false, bool $visible = true, string $type = 'default'): int
    {
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title), new PageForm(parent: $parent, tagId: $tag, pageType: $type, visible: (int) $visible));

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

    /**
     * @return array<string, string> the address removing each chip of the list, by its label
     */
    private function chipsOf(Crawler $screen): array
    {
        $chips = [];

        $screen->filterXPath('//*[@data-testid="cms-pages-active-filters"]//a[contains(concat(" ", normalize-space(@class), " "), " badge ")]')->each(static function (Crawler $chip) use (&$chips): void {
            $hidden = $chip->filterXPath('.//*[contains(concat(" ", normalize-space(@class), " "), " visually-hidden ")]');
            $label = trim(0 < $hidden->count() ? str_replace($hidden->text(''), '', $chip->text('')) : $chip->text(''));
            $chips[$label] = (string) $chip->attr('href');
        });

        return $chips;
    }

    /**
     * The state of the list an address gives (filters, sort), without the language, by key.
     *
     * @return array<string, mixed>
     */
    private function stateOf(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        unset($query['edit_language_id'], $query['edit_locale']);
        ksort($query);

        return $query;
    }

    /**
     * @return array<string, array{cells: list<string>, color: string, restore: Crawler}> the rows of the bin, by the title shown
     */
    private function binRowsOf(Crawler $screen): array
    {
        $rows = [];

        foreach ($screen->filterXPath('//tbody/tr') as $node) {
            $row = new Crawler($node);
            $cells = $row->filterXPath('.//td')->each(static fn (Crawler $cell): string => trim((string) preg_replace('/\s+/', ' ', $cell->text(''))));
            $color = (string) $row->filterXPath('.//td[3]//span')->first()->attr('class');
            $rows[$cells[0]] = ['cells' => $cells, 'color' => explode(' ', $color)[0], 'restore' => $row->filterXPath('.//form[contains(@action, "/restore")]')];
        }

        return $rows;
    }

    /** @return list<string> every number written in a text, in order */
    private function numbersIn(string $text): array
    {
        preg_match_all('/\d+/', $text, $matches);

        return $matches[0];
    }

    /** @param list<int> $pages */
    private function binnedAmong(array $pages): int
    {
        return \count(array_filter($pages, fn (int $id): bool => null !== $this->adminPages()->findDeleted($id)));
    }
}
