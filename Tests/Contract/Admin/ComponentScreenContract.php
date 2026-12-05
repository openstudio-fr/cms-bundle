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
use OpenStudio\CmsBundle\Content\ImageSection;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Admin\SectionFormBuilder;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\DomCrawler\Crawler;
use OpenStudio\CmsBundle\Tests\Unit\Content\Site\PriceTable;

/**
 * The screens of the components (`/admin/cms/components`: the list, the page of a component, the form that adds it to a
 * page, the gestures on a component of the site, the page of a candidate) requested over HTTP through the whole kernel by
 * an administrator: what they show, what each gesture writes, what is refused. It asserts on the `data-testid` of the
 * screens and on what the ports hold, selects by XPath, and holds no gesture of the generator (a Symfony application
 * serves none until step 7; the candidates are written to the ledger by hand). Thelia and a Symfony application play it;
 * what only one host has stays in that host's own test.
 */
trait ComponentScreenContract
{
    use GivesComponentCandidates;

    private const string COMPONENTS = '/admin/cms/components';

    private const string SITE = '/admin/cms/components/site';

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * A request sent as a script or a form of the same site would; the status of the answer.
     *
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    /**
     * The access of the administrator signed in is cut down to these rights: the settings (view), the settings (view and
     * update), or the settings and the pages (view), the three the contract asks for.
     *
     * @param array<string, list<AccessLevel>> $rights
     */
    abstract protected function signInWithRights(array $rights): void;

    /** The visitor of the next requests is signed in nowhere. */
    abstract protected function browseAsAnonymous(): void;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function adminPages(): CmsPageAdminRepository;

    abstract protected function siteComponents(): SiteComponentRepository;

    abstract protected function sectionCatalog(): SectionCatalog;

    abstract protected function sectionAvailability(): SectionAvailability;

    abstract protected function componentPreviewLink(): ComponentPreviewLink;

    /** A language of the site that is declared and switched off, and not the first of `twoLocales()`. */
    abstract protected function aLocaleSwitchedOff(): string;

    /** A save of the draft of another editor: the version of the draft moves. */
    abstract protected function bumpDraftVersion(int $pageId, string $locale): void;

    /**
     * The language of the screens first, then another active one.
     *
     * @return array{string, string}
     */
    abstract protected function twoLocales(): array;

    /** The first of `twoLocales()`. */
    abstract protected function locale(): string;

    /**
     * The row of the ledger a candidate is stored in takes this id, the row that had it (if any) is dropped: the unknown
     * ids the screens answer 404 to are only told from a fallback on the first row when that row is a candidate.
     */
    abstract protected function giveTheCandidateTheId(int $candidate, int $id): void;

    public function testTheListShowsEachComponentWithItsOriginItsUsageAndItsAvailability(): void
    {
        $before = (int) $this->cell($this->openScreen(self::COMPONENTS), 'pages', RichTextSection::NAME)->attr('data-pages');
        $this->givenAPage('Counted by the components', [new Section('intro', RichTextSection::NAME, ['html' => '<p>One.</p>'])]);

        $screen = $this->openScreen(self::COMPONENTS);

        self::assertSame($before + 1, (int) $this->cell($screen, 'pages', RichTextSection::NAME)->attr('data-pages'), 'The page is counted.');
        self::assertSame('1', $this->cell($screen, 'offered', RichTextSection::NAME)->attr('data-offered'));
        self::assertSame('module', $screen->filterXPath(\sprintf('//*[@data-testid="cms-component-row-%s"]', RichTextSection::NAME))->attr('data-origin'));
        self::assertSame(1, $this->cell($screen, 'see', ImageSection::NAME)->count(), 'Each row leads to the page of its component.');
        self::assertSame(self::COMPONENTS.'/'.ImageSection::NAME, parse_url((string) $this->cell($screen, 'see', ImageSection::NAME)->attr('href'), \PHP_URL_PATH));
        self::assertSame(0, $this->cell($screen, 'toggle', RichTextSection::NAME)->count(), 'Free text cannot be put away.');
        self::assertSame(1, $this->cell($screen, 'switch-disabled', RichTextSection::NAME)->count(), 'Its switch is drawn locked.');
        self::assertSame(1, $this->cell($screen, 'toggle', ImageSection::NAME)->count(), 'Another component may be.');
        self::assertSame($screen->filterXPath('//tbody/tr[@data-origin]')->count(), (int) $screen->filterXPath('//*[@data-testid="cms-components-filter-count-all"]')->text(''), 'The filter counts every row.');
    }

    public function testAComponentOfTheSiteIsListedFirstAndCountedWithItsOrigin(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);

        $screen = $this->openScreen(self::COMPONENTS);

        $first = $screen->filterXPath('//tbody/tr[@data-origin][1]');
        self::assertSame('site', $first->attr('data-origin'), 'The components made on this site come first.');
        self::assertSame('cms-component-row-Site:PriceTable', $first->attr('data-testid'));
        self::assertSame(1, (int) $screen->filterXPath('//*[@data-testid="cms-components-filter-count-site"]')->text(''));
        self::assertSame(1, $this->cell($screen, 'toggle', 'Site:PriceTable')->count(), 'A kept component may be put away.');
    }

    public function testAPrototypeIsOfferedToNobody(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);

        $screen = $this->openScreen(self::COMPONENTS);

        self::assertSame('0', $this->cell($screen, 'offered', 'Site:PriceTable')->attr('data-offered'));
        self::assertSame(0, $this->cell($screen, 'toggle', 'Site:PriceTable')->count(), 'Switching a prototype has no meaning yet.');
        self::assertSame(1, $this->openScreen(self::COMPONENTS.'/Site:PriceTable')->filterXPath('//*[@data-testid="cms-site-component-prototype"]')->count(), 'Its page says so.');
    }

    public function testTheAvailabilitySwitchPutsAComponentAwayAndBack(): void
    {
        self::assertSame(302, $this->toggle(ImageSection::NAME, false));
        self::assertSame(self::COMPONENTS, parse_url($this->lastLocation(), \PHP_URL_PATH));

        $list = $this->followTheRedirect();
        self::assertSame('0', $this->cell($list, 'offered', ImageSection::NAME)->attr('data-offered'));
        self::assertGreaterThan(0, $list->filterXPath('//*[contains(@class, "cms-toast--success") or contains(@class, "alert-success")]')->count(), 'The notice tells it.');
        self::assertNotNull($this->sectionCatalog()->find(ImageSection::NAME), 'The component is still known: the pages that use it render.');
        self::assertNotContains(ImageSection::NAME, $this->sectionCatalog()->offeredNames());

        self::assertSame(302, $this->toggle(ImageSection::NAME, true));

        self::assertSame('1', $this->cell($this->followTheRedirect(), 'offered', ImageSection::NAME)->attr('data-offered'));
        self::assertContains(ImageSection::NAME, $this->sectionCatalog()->offeredNames());
    }

    public function testFreeTextCannotBePutAwayAndAnUnknownNameIsRefused(): void
    {
        self::assertSame(400, $this->toggle(RichTextSection::NAME, false));
        self::assertContains(RichTextSection::NAME, $this->sectionCatalog()->offeredNames());
        self::assertSame(404, $this->toggle('Cms:Nothing', false));
    }

    public function testSeeingTheComponentsIsNotTheRightToPutThemAway(): void
    {
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View]]);

        $screen = $this->openScreen(self::COMPONENTS);

        self::assertSame(1, $this->cell($screen, 'offered', ImageSection::NAME)->count(), 'The list is readable.');
        self::assertSame(0, $screen->filterXPath('//*[starts-with(@data-testid, "cms-component-toggle-")]')->count(), 'No switch is offered.');
        self::assertSame(403, $this->sendRequest('POST', self::COMPONENTS.'/availability', ['_token' => $this->scriptToken($screen), 'component' => ImageSection::NAME, 'offered' => '0']));
        self::assertContains(ImageSection::NAME, $this->sectionCatalog()->offeredNames());
    }

    public function testTheNavigationOffersTheComponents(): void
    {
        $entry = $this->openScreen(self::COMPONENTS)->filterXPath('//*[@data-testid="bo-nav-cms-components"]');

        self::assertSame(1, $entry->count());
        self::assertSame(self::COMPONENTS, parse_url((string) $entry->attr('href'), \PHP_URL_PATH));
    }

    public function testThePageOfAModuleComponentHasItsSignedPreviewItsControlsItsPropsAndItsUsage(): void
    {
        $this->givenAPage('Uses the text', [new Section('intro', RichTextSection::NAME, ['html' => '<p>One.</p>'])]);
        $used = (int) $this->cell($this->openScreen(self::COMPONENTS), 'pages', RichTextSection::NAME)->attr('data-pages');
        self::assertGreaterThan(0, $used);

        $screen = $this->openScreen(self::COMPONENTS.'/'.RichTextSection::NAME);

        $frame = $screen->filterXPath('//*[@data-testid="cms-site-component-frame"]');
        self::assertSame(1, $frame->count(), 'The frame that draws the component.');
        self::assertMatchesRegularExpression('#^/cms-component-preview/section-cms:richtext/[a-z]{2}_[A-Z]{2}/\d+/[a-f0-9]{64}\?content=1$#', (string) $frame->attr('src'), 'Signed, the component alone first.');
        self::assertSame(200, $this->sendRequest('GET', (string) $frame->attr('src')), 'The signature opens it.');
        self::assertStringContainsString('A paragraph of text', $this->lastBody());
        self::assertSame(1, $screen->filterXPath('//form[@id="cms-component-controls"]')->count(), 'The controls.');
        self::assertSame(1, $screen->filterXPath('//form[@id="cms-component-controls"]//input[@name="_token"]')->count(), 'Their form carries the token.');
        self::assertSame($frame->attr('name'), $screen->filterXPath('//form[@id="cms-component-controls"]')->attr('target'), 'It is posted into the frame.');
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-testid="cms-site-component-props"]//tbody/tr')->count(), 'The table of the props documents them.');
        self::assertSame($used, (int) $screen->filterXPath('//*[@data-testid="cms-component-back"]/following-sibling::span[contains(@class, "badge")]')->first()->text(''), 'The pages that hold it are counted.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-copy"] | //*[@data-testid="cms-site-component-delete"] | //*[@data-testid="cms-component-settings"]')->count(), 'No management for what the site did not make.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-component-save-sample"]')->count(), 'Nor an example to rewrite.');
    }

    public function testThePageOfAComponentOfTheSiteAddsItsSettings(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);

        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-component-settings"]')->count(), 'Its settings.');
        self::assertSame(1, $screen->filterXPath('//form[@data-testid="cms-site-component-copy"]')->count());
        self::assertSame(1, $screen->filterXPath('//form[@data-testid="cms-site-component-delete"]')->count(), 'Deletable while no page holds it.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-template"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-component-save-sample"]')->count(), 'The values typed may become its example.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-prototype"] | //*[@data-testid="cms-site-component-promote"]')->count(), 'It is not a prototype.');
        self::assertSame(3, $screen->filterXPath('//*[@data-testid="cms-site-component-props"]//tbody/tr')->count(), 'Title, plans, tone.');
    }

    public function testAComponentThatAPageHoldsSaysSoAndCannotBeDeleted(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->givenAPage('Holds the table', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);

        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-in-use"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-delete"]')->count(), 'No delete button while a page holds it.');
        self::assertSame(1, (int) $this->cell($this->openScreen(self::COMPONENTS), 'pages', 'Site:PriceTable')->attr('data-pages'));
    }

    public function testAComponentNotOfferedToPagesHasNoFormToAddItToOne(): void
    {
        $this->sectionAvailability()->setOffered(ImageSection::NAME, false);
        $this->sectionCatalog()->reset();

        $screen = $this->openScreen(self::COMPONENTS.'/'.ImageSection::NAME);

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-component-add-to-page"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-frame"]')->count(), 'Its preview stays.');
    }

    public function testTheOldAddressOfAComponentOfTheSiteRedirectsForGood(): void
    {
        self::assertSame(301, $this->sendRequest('GET', self::SITE.'/PriceTable'));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
    }

    public function testWhatTheSiteDoesNotHoldHasNoScreen(): void
    {
        self::assertSame(404, $this->sendRequest('GET', self::COMPONENTS.'/Cms:Nothing'));
        self::assertSame(404, $this->sendRequest('GET', self::COMPONENTS.'/availability'), 'The address of the switch is not the page of a component.');
        self::assertSame(404, $this->sendRequest('GET', self::SITE.'/candidates/999999999'));
        self::assertSame(404, $this->sendRequest('GET', self::COMPONENTS.'/Site:Nothing'));
    }

    public function testTheFormThatAddsToAPageOffersThePageAndTheActiveLanguagesByLocale(): void
    {
        $screen = $this->openScreen(self::COMPONENTS.'/'.RichTextSection::NAME);
        $add = $screen->filterXPath('//*[@data-testid="cms-component-add-to-page"]');

        self::assertSame(1, $add->count());
        self::assertSame('cms-component-controls', $add->filterXPath('.//input[@name="page"]')->attr('form'), 'The page is posted with the values typed.');
        self::assertStringContainsString('/admin/cms/partials/sources/pages', (string) $add->filterXPath('.//input[@data-cms-picker]')->attr('data-cms-picker'), 'The pages are picked from the source of the bundle.');
        self::assertStringEndsWith('/add-to-page', (string) $add->filterXPath('.//button[@form="cms-component-controls"]')->attr('formaction'));
        self::assertSame('_self', $add->filterXPath('.//button[@form="cms-component-controls"]')->attr('formtarget'));

        $options = $add->filterXPath('.//select[@name="language"]/option');
        $locales = $options->each(static fn (Crawler $option): string => (string) $option->attr('value'));
        foreach ($locales as $locale) {
            self::assertMatchesRegularExpression('/^[a-z]{2}_[A-Z]{2}$/', $locale, 'A language is posted by its locale.');
        }

        self::assertContains($this->twoLocales()[0], $locales);
        self::assertContains($this->twoLocales()[1], $locales);
        self::assertSame($this->frameLocale($screen), (string) $add->filterXPath('.//select[@name="language"]/option[@selected]')->attr('value'), 'The language of the frame is the one chosen.');
        self::assertSame(1, $add->filterXPath('.//option[@selected]')->count(), 'And only it.');
    }

    public function testTheLanguageChosenByDefaultIsTheOneOfTheFrameWhateverItsPlaceInTheList(): void
    {
        // The host keeps the last language edited: the other one, which is not the first of the list.
        $this->openScreen('/admin/cms/pages?edit_locale='.$this->twoLocales()[1]);

        $screen = $this->openScreen(self::COMPONENTS.'/'.RichTextSection::NAME);

        self::assertSame($this->frameLocale($screen), (string) $screen->filterXPath('//*[@data-testid="cms-component-language"]/option[@selected]')->attr('value'));
    }

    public function testTheScreenNamesItsLanguageWhereItCarriesOne(): void
    {
        $screen = $this->openScreen(self::COMPONENTS.'/'.RichTextSection::NAME);
        $frame = $this->frameLocale($screen);

        self::assertMatchesRegularExpression('/^[a-z]{2}_[A-Z]{2}$/', $frame, 'Never a bare language code.');
        self::assertContains($frame, $this->twoLocales());
        self::assertSame($frame, $screen->filterXPath('//*[@data-testid="cms-component-controls"]')->attr('data-cms-picker-locale'), 'The pickers of the values name the pages in it.');
        self::assertSame($frame, $screen->filterXPath('//*[@data-testid="cms-component-add-to-page"]')->attr('data-cms-picker-locale'));
        self::assertStringContainsString($frame, (string) $screen->filterXPath('//*[@data-testid="cms-component-page"]')->attr('data-cms-picker'), 'The picker of the page too.');
    }

    public function testTheSectionIsAddedAtTheEndOfTheDraftInTheLanguagePostedAndNothingIsPublished(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenAPage('Two languages', [$this->intro('Le français')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Two languages'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The english')]));
        $this->pageWriter()->publish($id, $other);
        $published = $this->publishedHtml($id, $other);
        $values = $this->controlValues(RichTextSection::NAME);
        $values[SectionFormBuilder::COMPONENT_FORM]['html'] = '<p>Typed in the controls</p>';

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id, 'language' => $other] + $values));

        $sections = $this->draftSections($id, $other);
        self::assertCount(2, $sections);
        self::assertSame(RichTextSection::NAME, $sections[1]->component, 'At the end of the draft.');
        self::assertSame('<p>Typed in the controls</p>', $sections[1]->props['html'], 'With the values typed.');
        self::assertCount(1, $this->draftSections($id, $first), 'The draft of the other language is as it was.');
        self::assertSame($published, $this->publishedHtml($id, $other), 'Nothing is published.');
        self::assertStringNotContainsString('Typed in the controls', (string) $this->publishedHtml($id, $other));
        self::assertStringContainsString('Typed in the controls', (string) $this->adminPages()->draftHtml($this->livePage($id), $other), 'The draft is drawn again with the section.');
    }

    public function testTheRedirectOpensTheContentEditorInTheLanguagePostedWhateverTheLastScreenWas(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenAPage('Language kept', [$this->intro('Un')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Language kept'));
        $values = $this->controlValues(RichTextSection::NAME);
        // The language the host remembers is the first, the one of the last screen opened.
        $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $first));

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id, 'language' => $other] + $values));

        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $other), $this->lastLocation());
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count(), 'The editor tells the section was added.');
        self::assertCount(1, $this->draftSections($id, $first), 'The language the editor was last in is not written.');
    }

    public function testAPageWithNothingWrittenStartsItsDraftWithTheSection(): void
    {
        $id = $this->givenAPage('Nothing written', []);
        $values = $this->controlValues(RichTextSection::NAME);

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id, 'language' => $this->locale()] + $values));

        self::assertSame([RichTextSection::NAME], array_map(static fn (Section $section): string => $section->component, $this->draftSections($id)));
    }

    public function testASaveLandedBeforeTheReadIsTheDraftTheSectionIsAddedTo(): void
    {
        $id = $this->givenAPage('Saved meanwhile', [$this->intro('Un')]);
        $values = $this->controlValues(RichTextSection::NAME);
        $this->bumpDraftVersion($id, $this->locale());

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id, 'language' => $this->locale()] + $values));

        self::assertStringContainsString('/content', $this->lastLocation(), 'The editor.');
        self::assertCount(2, $this->draftSections($id), 'The version read with the draft is the one checked: the section was added.');
    }

    public function testTheAdditionIsAStepUndoPutsBack(): void
    {
        $id = $this->givenAPage('Undone', [$this->intro('Un')]);
        $values = $this->controlValues(RichTextSection::NAME);
        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id, 'language' => $this->locale()] + $values));
        self::assertCount(2, $this->draftSections($id));

        $screen = $this->openScreen($this->contentUrl($id));
        $version = (string) $screen->filterXPath('//input[@name="draft_version"]')->attr('value');
        $token = (string) $screen->filterXPath('//form[starts-with(@action, "/admin/cms/pages/")]//input[@name="_token"]')->attr('value');

        self::assertSame(302, $this->sendRequest('POST', \sprintf('/admin/cms/pages/%d/content/undo?edit_locale=%s', $id, $this->locale()), ['_token' => $token, 'draft_version' => $version]));
        self::assertCount(1, $this->draftSections($id), 'The addition was one step of the history.');
    }

    public function testEveryRefusalComesBackToTheComponentWithAMessageAndAddsNothing(): void
    {
        $id = $this->givenAPage('Refusals', [$this->intro('Un')]);
        $bin = $this->givenAPage('In the bin', [$this->intro('Un')]);
        $this->pageWriter()->moveToTrash($bin);
        $values = $this->controlValues(RichTextSection::NAME);
        $component = self::COMPONENTS.'/'.RichTextSection::NAME;
        $off = $this->aLocaleSwitchedOff();

        $refusals = [
            'An unknown page' => ['page' => 999999999, 'language' => $this->locale()],
            'A page in the bin' => ['page' => $bin, 'language' => $this->locale()],
            'A language the site has not' => ['page' => $id, 'language' => 'xx_XX'],
            'A language switched off' => ['page' => $id, 'language' => $off],
        ];

        foreach ($refusals as $why => $posted) {
            self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), $posted + $values), $why);
            self::assertSame($component, parse_url($this->lastLocation(), \PHP_URL_PATH), $why.' comes back to the component.');
            self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count(), $why.' is said.');
        }

        self::assertStringContainsString('not active', $this->sayings($this->postedTo(['page' => $id, 'language' => $off] + $values)), 'A language off is said as such.');
        self::assertCount(1, $this->draftSections($id), 'Nothing was added.');
    }

    /**
     * The submit button of the form carries `formnovalidate` and the field of the page is not `required`: a page left
     * empty is posted and reads as no page: the editor gets the message "This page does not exist: choose one in the
     * list", not a 400 (main answered 400, `getInt()` throwing on the empty value).
     */
    public function testAPageLeftEmptyIsSaidAndNotAnErrorPage(): void
    {
        $id = $this->givenAPage('No page chosen', [$this->intro('Un')]);
        $values = $this->controlValues(RichTextSection::NAME);

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => '', 'language' => $this->locale()] + $values));

        self::assertSame(self::COMPONENTS.'/'.RichTextSection::NAME, parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertCount(1, $this->draftSections($id));
    }

    public function testPropsTheComponentRefusesAreNotAdded(): void
    {
        $id = $this->givenAPage('Refused props', [$this->intro('Un')]);
        $values = $this->controlValues(ImageSection::NAME);
        $values[SectionFormBuilder::COMPONENT_FORM] = ['image' => '', 'width' => 'enormous'];

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(ImageSection::NAME), ['page' => $id, 'language' => $this->locale()] + $values));

        self::assertSame(self::COMPONENTS.'/'.ImageSection::NAME, parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count());
        self::assertCount(1, $this->draftSections($id));
    }

    public function testAComponentTheSiteDoesNotOfferToPagesIsNotAdded(): void
    {
        $id = $this->givenAPage('Put away', [$this->intro('Un')]);
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $priceValues = $this->controlValues('Site:PriceTable');
        $this->sectionAvailability()->setOffered('Site:PriceTable', false);
        $this->sectionCatalog()->reset();

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl('Site:PriceTable'), ['page' => $id, 'language' => $this->locale()] + $priceValues));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertCount(1, $this->draftSections($id), 'A component put away is not added.');
    }

    public function testAComponentTheCatalogueDoesNotHoldIsNotAdded(): void
    {
        $id = $this->givenAPage('Nothing like it', [$this->intro('Un')]);
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS));

        self::assertSame(404, $this->sendRequest('POST', $this->addUrl('Cms:Nothing'), ['_token' => $token, 'page' => $id, 'language' => $this->locale()]));
        self::assertCount(1, $this->draftSections($id));
    }

    public function testAddingToAPageTakesTheRightToChangePages(): void
    {
        $id = $this->givenAPage('Read only', [$this->intro('Un')]);
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View], CmsResources::PAGE => [AccessLevel::View]]);

        $screen = $this->openScreen(self::COMPONENTS.'/'.RichTextSection::NAME);

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-component-add-to-page"]')->count(), 'No form without the right.');
        self::assertSame(403, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['_token' => $this->scriptToken($screen), 'page' => $id, 'language' => $this->locale()]));
        self::assertCount(1, $this->draftSections($id));
    }

    public function testTheSwitchSaysWhatItDidAndTheAddressOfTheSwitchIsNotReachedByAGet(): void
    {
        $this->toggle(ImageSection::NAME, false);
        $said = $this->sayings(null);
        self::assertStringContainsString('no longer offered to the generator', $said);

        $this->toggle(ImageSection::NAME, true);
        $said = $this->sayings(null);
        self::assertStringContainsString('is offered to the generator again', $said);
        self::assertStringNotContainsString('no longer', $said);

        // A route that takes a GET would answer 403 to who may only read (the page of a component named so says 404).
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View]]);
        self::assertSame(404, $this->sendRequest('GET', self::COMPONENTS.'/availability'));
    }

    public function testAComponentIsAddedToAPageByAPostOnly(): void
    {
        $id = $this->givenAPage('Not by a get', [$this->intro('Un')]);

        self::assertSame(405, $this->sendRequest('GET', $this->addUrl(RichTextSection::NAME).'?page='.$id.'&language='.$this->locale()));
        self::assertCount(1, $this->draftSections($id));
    }

    public function testNoLanguagePostedIsTheLanguageBeingEdited(): void
    {
        $id = $this->givenAPage('No language posted', [$this->intro('Un')]);
        $values = $this->controlValues(RichTextSection::NAME);
        // The select of the language belongs to the form of the controls: it is posted with them, and a script need not.
        unset($values['language']);

        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), ['page' => $id] + $values));

        self::assertStringStartsWith(\sprintf('/admin/cms/pages/%d/content', $id), (string) parse_url($this->lastLocation(), \PHP_URL_PATH), 'The editor lands on the content of the page, not back on the component.');
        self::assertCount(2, $this->draftSections($id), 'The section is added in the language being edited.');
    }

    /**
     * The sample of a component of the site is not checked when it is saved: a choice outside its list is a sample the
     * component refuses when its controls are drawn.
     */
    public function testAComponentWhoseSampleItRefusesHasItsPageWithoutControlsAndWithoutTheFormThatAddsItToAPage(): void
    {
        $this->siteComponents()->save(PriceTable::component(sample: ['plans' => [['name' => 'Basic']], 'tone' => 'purple']), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();

        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');

        self::assertSame(0, $screen->filterXPath('//form[@id="cms-component-controls"]')->count(), 'Nothing to type in.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-component-add-to-page"]')->count(), 'Without the values, nothing to add to a page.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-frame"]')->count(), 'The frame stays, and says why.');
    }

    public function testAComponentOfTheSiteThatIsPutAwayIsToldNotOffered(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        self::assertStringNotContainsString('Not offered to the generator', $this->openScreenBody(self::COMPONENTS.'/Site:PriceTable'));

        $this->sectionAvailability()->setOffered('Site:PriceTable', false);
        $this->sectionCatalog()->reset();

        self::assertStringContainsString('Not offered to the generator', $this->openScreenBody(self::COMPONENTS.'/Site:PriceTable'));
    }

    public function testEveryWriteOfTheScreensWithoutTheTokenIsRefused(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);
        $id = $this->givenAPage('No token', [$this->intro('Un')]);
        $candidate = $this->givenACandidate(PriceTable::component());

        $writes = [
            self::COMPONENTS.'/availability' => ['component' => ImageSection::NAME, 'offered' => '0'],
            $this->addUrl(RichTextSection::NAME) => ['page' => $id, 'language' => $this->locale()],
            self::SITE.'/PriceTable/promote' => [],
            self::SITE.'/PriceTable/sample' => [],
            self::SITE.'/PriceTable/copy' => ['code' => 'PriceTableDark', 'label' => 'Dark'],
            self::SITE.'/PriceTable/delete' => [],
            self::SITE.'/candidates/'.$candidate.'/keep' => [],
        ];

        foreach ($writes as $url => $values) {
            self::assertSame(403, $this->sendRequest('POST', $url, $values), $url.' without the token.');
            self::assertSame(403, $this->sendRequest('POST', $url, ['_token' => 'forged'] + $values), $url.' with a forged token.');
        }

        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTable'));
        self::assertNull($this->siteComponents()->find('PriceTableDark'));
        self::assertContains(ImageSection::NAME, $this->sectionCatalog()->offeredNames());
        self::assertCount(1, $this->draftSections($id));
    }

    public function testTheTypedPropsBecomeTheExampleOfAComponentOfTheSiteAndItsStatusStays(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);
        $values = $this->controlValues('Site:PriceTable');
        $values[SectionFormBuilder::COMPONENT_FORM] = $this->typedPlans('Typed plans');

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/sample', $values));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertSame('Typed plans', $this->siteComponents()->find('PriceTable')?->sample['title'], 'The example is what was typed.');
        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTable'), 'A prototype stays a prototype.');
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--success") or contains(@class, "alert-success")]')->count());
    }

    public function testPropsTheComponentRefusesAreNotKeptAsItsExample(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $values = $this->controlValues('Site:PriceTable');
        $values[SectionFormBuilder::COMPONENT_FORM] = $this->typedPlans('Refused') + ['tone' => 'purple'];
        $values[SectionFormBuilder::COMPONENT_FORM]['tone'] = 'purple';

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/sample', $values));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count());
        self::assertSame('Our plans', $this->siteComponents()->find('PriceTable')?->sample['title']);
    }

    public function testACopyIsAPrototypeHoldingWhatItsSourceHolds(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY, css: '.plan { padding: 1rem; }');
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS.'/Site:PriceTable'));

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/copy', ['_token' => $token, 'code' => 'PriceTableDark', 'label' => 'Dark prices']));

        self::assertSame(self::COMPONENTS.'/Site:PriceTableDark', parse_url($this->lastLocation(), \PHP_URL_PATH));
        $copy = $this->siteComponents()->find('PriceTableDark');
        self::assertNotNull($copy);
        self::assertSame('Dark prices', $copy->label);
        self::assertSame(PriceTable::TEMPLATE, $copy->template);
        self::assertSame('.plan { padding: 1rem; }', $copy->css);
        self::assertSame(PriceTable::component()->sample['plans'], $copy->sample['plans'], 'The example too.');
        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTableDark'), 'A copy is a prototype.');
        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('PriceTable'), 'The source does not change.');
    }

    public function testACopyUnderACodeTakenOrMalformedLeavesNothingBehind(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS.'/Site:PriceTable'));

        foreach (['PriceTable', 'lowercase', 'Bad code', ''] as $code) {
            self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/copy', ['_token' => $token, 'code' => $code, 'label' => 'Copy']), '"'.$code.'"');
            self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
            self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count(), '"'.$code.'" is refused.');
        }

        self::assertNull($this->siteComponents()->find('lowercase'));
        self::assertSame('Price table', $this->siteComponents()->find('PriceTable')?->label, 'The component of that code is as it was.');
    }

    public function testAPrototypeKeptForTheWholeSiteIsOfferedLikeTheOthers(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);
        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-promote"]')->count());
        $form = $screen->filterXPath('//form[@data-testid="cms-site-component-promote"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('PriceTable'));
        self::assertSame('1', $this->cell($this->openScreen(self::COMPONENTS), 'offered', 'Site:PriceTable')->attr('data-offered'));
        self::assertSame(0, $this->openScreen(self::COMPONENTS.'/Site:PriceTable')->filterXPath('//*[@data-testid="cms-site-component-promote"]')->count(), 'Nothing left to promote.');
    }

    public function testAComponentIsDeletedOnlyOnceNoPageHoldsIt(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->sectionAvailability()->setOffered('Site:PriceTable', false);
        $id = $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS.'/Site:PriceTable'));

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/delete', ['_token' => $token]));
        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH), 'Back to its page.');
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count());
        self::assertNotNull($this->siteComponents()->find('PriceTable'), 'A page holds it: it stays.');

        $this->pageWriter()->saveContent($id, $this->locale(), new Document([$this->intro('Un')]));
        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/delete', ['_token' => $token]));

        self::assertSame(self::COMPONENTS, parse_url($this->lastLocation(), \PHP_URL_PATH), 'The list.');
        self::assertNull($this->siteComponents()->find('PriceTable'), 'No page holds it any more.');
        self::assertNotContains('Site:PriceTable', $this->sectionAvailability()->disabled(), 'It leaves no name behind in the list of the ones put away.');
    }

    public function testAComponentThatAnotherDrawsIsNotDeletedEither(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->siteComponents()->save(new SiteComponent('PriceCaller', 'Price caller', 'Draws the table.', [], [], '<div class="caller">{{ cms_component("PriceTable", {}) }}</div>', ''), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();

        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-callers"]')->count(), 'The page names who draws it.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-drawn"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-delete"]')->count());
        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/delete', ['_token' => $this->scriptToken($screen)]));
        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count());
        self::assertNotNull($this->siteComponents()->find('PriceTable'), 'Another component draws it: it stays.');
    }

    public function testTheScreenOfACandidateShowsItsProposalItsPreviewAndWhatKeepingItDoes(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component());

        $screen = $this->openScreen(self::SITE.'/candidates/'.$candidate);

        self::assertSame('done', $screen->filterXPath('//*[@data-testid="cms-site-component-outcome"]')->attr('data-status'));
        self::assertSame(1, $screen->filterXPath('//form[@data-testid="cms-site-component-keep"]')->count());
        self::assertSame(3, $screen->filterXPath('//*[@data-testid="cms-site-component-props"]//tbody/tr')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-template"]')->count());
        $frame = (string) $screen->filterXPath('//*[@data-testid="cms-site-component-frame"]')->attr('src');
        self::assertMatchesRegularExpression('#^/cms-component-preview/candidate-'.$candidate.'/[a-z]{2}_[A-Z]{2}/\d+/[a-f0-9]{64}$#', $frame);
        self::assertSame(200, $this->sendRequest('GET', $frame));
        self::assertStringContainsString('class="cms-site cms-site--price-table"', $this->lastBody(), 'The sample is drawn in the theme.');
        self::assertNull($this->siteComponents()->find('PriceTable'), 'Nothing is kept before the editor says so.');
    }

    public function testKeepingACandidateMakesAComponentOfTheSiteAndFilesItsCall(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component());
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('PriceTable'));
        self::assertSame($candidate, $this->siteComponents()->generationOf('PriceTable'), 'The version in place is the call it came from.');
        $screen = $this->followTheRedirect();
        self::assertGreaterThan(0, $screen->filterXPath('//*[contains(@class, "cms-toast--success") or contains(@class, "alert-success")]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-history"]/li')->count(), 'Its history starts with the request.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-component-in-place"]')->count(), 'And marks the version in place.');
        self::assertSame(1, $this->cell($this->openScreen(self::COMPONENTS), 'toggle', 'Site:PriceTable')->count(), 'It is a component like the others.');
        self::assertSame(1, $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//*[@data-testid="cms-site-component-in-place"]')->count(), 'The candidate says it is the version in place.');
    }

    public function testKeepingAChangeReplacesTheComponentAndDrawsTheDraftsAgain(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $id = $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);
        $candidate = $this->givenACandidate(PriceTable::component(css: '.plan { padding: 1rem; }'), $this->siteComponents()->idOf('PriceTable'));
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame('.plan { padding: 1rem; }', $this->siteComponents()->find('PriceTable')?->css);
        self::assertSame($candidate, $this->siteComponents()->generationOf('PriceTable'));
        self::assertStringContainsString('1 draft(s) drawn again', $this->sayings(null), 'The draft that holds it is drawn again.');
        self::assertCount(1, $this->draftSections($id));
    }

    public function testAVersionThatBreaksAPageIsNotKept(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);
        $candidate = $this->givenACandidate(PriceTable::renamingThePlanName(), $this->siteComponents()->idOf('PriceTable'));
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(self::SITE.'/candidates/'.$candidate, parse_url($this->lastLocation(), \PHP_URL_PATH), 'Back to the candidate.');
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--danger") or contains(@class, "alert-danger")]')->count());
        self::assertSame(PriceTable::TEMPLATE, $this->siteComponents()->find('PriceTable')?->template, 'The component is as it was.');
    }

    public function testACallThatWroteNoComponentHasNothingToKeep(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component(), status: GenerationHistory::STATUS_REFUSED);

        $screen = $this->openScreen(self::SITE.'/candidates/'.$candidate);

        self::assertSame('refused', $screen->filterXPath('//*[@data-testid="cms-site-component-outcome"]')->attr('data-status'));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-keep"]')->count());
        self::assertSame(404, $this->sendRequest('POST', self::SITE.'/candidates/'.$candidate.'/keep', ['_token' => $this->scriptToken($screen)]), 'Nor can it be posted to.');
    }

    public function testAnUnknownCandidateHasNoScreenAndIsNotKeptAsAnotherOne(): void
    {
        $candidate = $this->givenACandidate(PriceTable::component());
        $this->giveTheCandidateTheId($candidate, 1);
        $token = $this->scriptToken($this->openScreen(self::SITE.'/candidates/1'));

        self::assertSame(404, $this->sendRequest('GET', self::SITE.'/candidates/2147483000'), 'Not the first candidate under another number.');
        self::assertSame(404, $this->sendRequest('POST', self::SITE.'/candidates/2147483000/keep', ['_token' => $token]));
        self::assertNull($this->siteComponents()->find('PriceTable'), 'Nothing is kept as the first candidate.');
    }

    public function testTheScreenOfACandidateLeadsBackToTheComponentItWasKeptAsAndCountsItsPages(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);
        $candidate = $this->givenACandidate(PriceTable::component(css: '.plan { padding: 1rem; }'), $this->siteComponents()->idOf('PriceTable'));

        $screen = $this->openScreen(self::SITE.'/candidates/'.$candidate);

        self::assertSame(1, $screen->filterXPath('//header//a[@href="'.self::COMPONENTS.'/Site:PriceTable"]')->count(), 'The way back is the component.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-site-candidate-pages-open"]')->count(), 'The pages that hold the component are offered.');

        $other = $this->givenACandidate(new SiteComponent('Other', 'Other', 'Another one.', [], [], '<p>Other</p>', ''));
        $alone = $this->openScreen(self::SITE.'/candidates/'.$other);

        self::assertSame(0, $alone->filterXPath('//header//a[@href="'.self::COMPONENTS.'/Site:PriceTable"]')->count());
        self::assertSame(0, $alone->filterXPath('//*[@data-testid="cms-site-candidate-pages-open"]')->count(), 'A component not kept has no page.');
    }

    public function testACallThatFoundTheComponentTheSiteHasLinksItOnlyWhileItIsThere(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $there = $this->givenACandidateThatIsAlreadyThere('Site:PriceTable');
        $gone = $this->givenACandidateThatIsAlreadyThere('Site:Gone');

        $link = $this->openScreen(self::SITE.'/candidates/'.$there)->filterXPath('//*[@data-testid="cms-site-component-existing"]');
        self::assertSame(1, $link->count());
        self::assertSame(1, $link->filterXPath('.//a[@href="'.self::COMPONENTS.'/Site:PriceTable"]')->count(), 'A component the site holds has its screen.');

        $unlinked = $this->openScreen(self::SITE.'/candidates/'.$gone)->filterXPath('//*[@data-testid="cms-site-component-existing"]');
        self::assertSame(1, $unlinked->count());
        self::assertStringContainsString('Site:Gone', $unlinked->text(''), 'The name is said.');
        self::assertSame(0, $unlinked->filterXPath('.//a')->count(), 'A component the site no longer holds has no link.');
    }

    public function testAVersionThatBreaksAComponentThatDrawsItIsNotKept(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->siteComponents()->save(new SiteComponent('PriceCaller', 'Price caller', 'Draws the table.', [], [], '<div class="caller">{{ cms_component("PriceTable", {title: "Our plans"}) }}</div>', ''), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();
        $withoutTitle = PriceTable::component();
        $version = new SiteComponent($withoutTitle->code, $withoutTitle->label, $withoutTitle->description, \array_slice($withoutTitle->props, 1), ['plans' => $withoutTitle->sample['plans']], '<section>{% for plan in props.plans %}<h3>{{ plan.name }}</h3>{% endfor %}</section>', '');
        $candidate = $this->givenACandidate($version, $this->siteComponents()->idOf('PriceTable'));
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame(self::SITE.'/candidates/'.$candidate, parse_url($this->lastLocation(), \PHP_URL_PATH), 'Back to the candidate.');
        $said = $this->sayings(null);
        self::assertStringContainsString('PriceCaller', $said, 'The component that draws it is named.');
        self::assertSame(PriceTable::TEMPLATE, $this->siteComponents()->find('PriceTable')?->template, 'The component is as it was.');
    }

    public function testKeepingAVersionDrawsTheDraftsAgainAndTheCatalogueReadsTheNewVersionAfterwards(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $id = $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample)]);
        self::assertSame('Our plans', $this->sectionCatalog()->find('Site:PriceTable')?->sample()['title'], 'The catalogue is built before the version is kept.');
        // The version draws a component of the catalogue: checking its calls builds the catalogue before it is kept.
        $version = PriceTable::component('<section class="price-table-v2">{{ cms_component("cms:heading", {text: "Plans", level: "h3"}) }}{% for plan in props.plans %}<h3>{{ plan.name }}</h3>{% endfor %}</section>', sample: ['title' => 'Version two', 'plans' => [['name' => 'Basic']]]);
        $candidate = $this->givenACandidate($version, $this->siteComponents()->idOf('PriceTable'));
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString('price-table-v2', (string) $this->adminPages()->draftHtml($this->livePage($id), $this->locale()), 'The draft is drawn with the version kept.');
        self::assertSame('Version two', $this->sectionCatalog()->find('Site:PriceTable')?->sample()['title'], 'The catalogue of the application holds the version kept.');
        self::assertSame('Version two', $this->controlValues('Site:PriceTable')[SectionFormBuilder::COMPONENT_FORM]['title'], 'The catalogue is read again.');
    }

    public function testADraftThatCannotBeDrawnAgainWithTheVersionKeptIsLeftAndNamed(): void
    {
        // A draft that holds a component the site has since lost: it cannot be drawn again, whatever version is kept.
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $this->siteComponents()->save(new SiteComponent('Other', 'Other', 'Another one.', [['name' => 'text', 'type' => 'text', 'label' => 'Text']], ['text' => 'Other'], '<p>{{ props.text }}</p>', ''), SiteComponentRepository::STATUS_READY);
        $this->sectionCatalog()->reset();
        $id = $this->givenAPage('Holds it', [new Section('plans', 'Site:PriceTable', PriceTable::component()->sample), new Section('other', 'Site:Other', ['text' => 'Other'])]);
        $before = $this->adminPages()->draftHtml($this->livePage($id), $this->locale());
        $this->siteComponents()->delete('Other');
        $this->sectionCatalog()->reset();
        $version = PriceTable::component('<section class="price-table-v3">{% for plan in props.plans %}<h3>{{ plan.name }}</h3>{% endfor %}</section>');
        $candidate = $this->givenACandidate($version, $this->siteComponents()->idOf('PriceTable'));
        $form = $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//form[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $screen = $this->followTheRedirect();
        self::assertGreaterThan(0, $screen->filterXPath('//*[contains(@class, "cms-toast--warning") or contains(@class, "alert-warning")]')->count(), 'The draft left as it was is named.');
        self::assertStringContainsString(\sprintf('#%d (%s)', $id, $this->locale()), $this->sayings($screen));
        self::assertSame($before, $this->adminPages()->draftHtml($this->livePage($id), $this->locale()));
    }

    public function testAKeptComponentIsNotPromotedAgain(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS.'/Site:PriceTable'));

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/promote', ['_token' => $token]));

        self::assertSame(self::COMPONENTS.'/Site:PriceTable', parse_url($this->lastLocation(), \PHP_URL_PATH));
        self::assertSame(0, $this->followTheRedirect()->filterXPath('//*[contains(@class, "cms-toast--success") or contains(@class, "alert-success")]')->count(), 'Nothing was promoted: nothing is said.');
        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('PriceTable'));
    }

    public function testTheCatalogueReadsTheExampleAfterItIsRewritten(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_READY);
        $values = $this->controlValues('Site:PriceTable');
        $values[SectionFormBuilder::COMPONENT_FORM] = $this->typedPlans('Typed again');
        self::assertSame('Our plans', $this->sectionCatalog()->find('Site:PriceTable')?->sample()['title'], 'The catalogue is built before the gesture.');

        self::assertSame(302, $this->sendRequest('POST', self::SITE.'/PriceTable/sample', $values));

        self::assertSame('Typed again', $this->sectionCatalog()->find('Site:PriceTable')?->sample()['title'], 'The catalogue of the application holds the new example.');

        self::assertSame('Typed again', $this->controlValues('Site:PriceTable')[SectionFormBuilder::COMPONENT_FORM]['title'], 'The controls of the page start from the new example.');
    }

    public function testWhatTheSiteDoesNotHoldCannotBeChanged(): void
    {
        $token = $this->scriptToken($this->openScreen(self::COMPONENTS));

        foreach (['promote', 'sample', 'copy', 'delete'] as $gesture) {
            self::assertSame(404, $this->sendRequest('POST', self::SITE.'/Nothing/'.$gesture, ['_token' => $token, 'code' => 'Other', 'label' => 'Other']), $gesture.' of a code the site has not.');
        }

        self::assertSame(404, $this->sendRequest('POST', self::SITE.'/RichText/sample', ['_token' => $token]), 'A component of the module has no example to rewrite.');
        self::assertSame(404, $this->sendRequest('POST', self::SITE.'/candidates/999999999/keep', ['_token' => $token]));
    }

    public function testTheGesturesOnAComponentOfTheSiteTakeTheRightToMakeOne(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);
        $candidate = $this->givenACandidate(PriceTable::component(css: '.plan { color: red; }'), $this->siteComponents()->idOf('PriceTable'));
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View, AccessLevel::Update]]);
        $screen = $this->openScreen(self::COMPONENTS.'/Site:PriceTable');
        $token = $this->scriptToken($screen);

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-site-component-promote"] | //*[@data-testid="cms-component-save-sample"] | //*[@data-testid="cms-site-component-copy"] | //*[@data-testid="cms-site-component-delete"]')->count(), 'No gesture is offered.');
        self::assertSame(0, $this->openScreen(self::SITE.'/candidates/'.$candidate)->filterXPath('//*[@data-testid="cms-site-component-keep"]')->count());

        foreach (['/PriceTable/promote', '/PriceTable/sample', '/PriceTable/copy', '/PriceTable/delete', '/candidates/'.$candidate.'/keep'] as $path) {
            self::assertSame(403, $this->sendRequest('POST', self::SITE.$path, ['_token' => $token, 'code' => 'PriceTableDark', 'label' => 'Dark']), $path);
        }

        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTable'));
        self::assertNull($this->siteComponents()->find('PriceTableDark'));
        self::assertSame('', $this->siteComponents()->find('PriceTable')?->css);
    }

    public function testAnAnonymousVisitorHasNoScreenAndNoGesture(): void
    {
        $this->givenThePriceTable(SiteComponentRepository::STATUS_DRAFT);
        $candidate = $this->givenACandidate(PriceTable::component());
        $this->browseAsAnonymous();

        foreach ([self::COMPONENTS, self::COMPONENTS.'/'.RichTextSection::NAME, self::COMPONENTS.'/Site:PriceTable', self::SITE.'/new', self::SITE.'/candidates/'.$candidate] as $url) {
            $status = $this->sendRequest('GET', $url);
            self::assertContains($status, [302, 401, 403], $url);

            if (302 === $status) {
                self::assertStringNotContainsString('data-testid="cms-component', $this->lastBody(), $url.' shows nothing.');
            }
        }

        foreach ([self::COMPONENTS.'/availability', $this->addUrl(RichTextSection::NAME), self::SITE.'/PriceTable/promote', self::SITE.'/PriceTable/copy', self::SITE.'/PriceTable/delete', self::SITE.'/candidates/'.$candidate.'/keep'] as $url) {
            self::assertContains($this->sendRequest('POST', $url, ['_token' => 'forged', 'component' => ImageSection::NAME, 'offered' => '0']), [302, 401, 403], $url);
        }

        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTable'));
        self::assertContains(ImageSection::NAME, $this->sectionCatalog()->offeredNames());
    }

    private function givenThePriceTable(string $status, string $css = ''): void
    {
        $this->siteComponents()->save(PriceTable::component(css: $css), $status);
        $this->sectionCatalog()->reset();
    }

    /**
     * @param list<Section> $sections
     */
    private function givenAPage(string $title, array $sections, ?string $locale = null): int
    {
        $locale ??= $this->locale();
        $id = $this->pageWriter()->saveDraft(null, $locale, new PageDraft(title: $title));

        if ([] !== $sections) {
            $this->pageWriter()->saveContent($id, $locale, new Document($sections));
        }

        return $id;
    }

    private function intro(string $text): Section
    {
        return new Section('intro', RichTextSection::NAME, ['html' => \sprintf('<h2>Intro</h2><p>%s</p>', $text)]);
    }

    private function openScreenBody(string $url): string
    {
        $this->openScreen($url);

        return $this->lastBody();
    }

    private function addUrl(string $name): string
    {
        return \sprintf('%s/%s/add-to-page', self::COMPONENTS, $name);
    }

    private function contentUrl(int $id): string
    {
        return \sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $this->locale());
    }

    /** The row of a component on the list, by the column. */
    private function cell(Crawler $screen, string $column, string $component): Crawler
    {
        return $screen->filterXPath(\sprintf('//*[@data-testid="cms-component-%s-%s"]', $column, $component));
    }

    private function toggle(string $component, bool $offered): int
    {
        $switch = $this->openScreen(self::COMPONENTS)->filterXPath(\sprintf('//*[@data-testid="cms-component-toggle-%s"]/ancestor::form[1]', $component));

        if (0 === $switch->count()) {
            // No switch for it (free text): the form is posted as a script would.
            $token = $this->scriptToken($this->lastScreen());

            return $this->sendRequest('POST', self::COMPONENTS.'/availability', ['_token' => $token, 'component' => $component, 'offered' => $offered ? '1' : '0']);
        }

        $form = $switch->form();

        return $this->sendRequest('POST', $form->getUri(), ['offered' => $offered ? '1' : '0'] + $form->getPhpValues());
    }

    /**
     * The values of the controls of the page of a component, as the form of the page posts them: the token and the props
     * of the example.
     *
     * @return array<string, mixed>
     */
    private function controlValues(string $name): array
    {
        $form = $this->openScreen(self::COMPONENTS.'/'.$name)->filterXPath('//form[@id="cms-component-controls"]');
        self::assertSame(1, $form->count(), 'The page of '.$name.' has its controls.');

        return $form->form()->getPhpValues();
    }

    /** @return array<string, mixed> */
    private function typedPlans(string $title): array
    {
        return ['title' => $title, 'tone' => 'dark', 'plans' => [['name' => 'Solo', 'price' => '5 €', 'details' => '<p>One</p>', 'featured' => '1']]];
    }

    /** The locale of the frame, the one the preview link names. */
    private function frameLocale(Crawler $screen): string
    {
        self::assertSame(1, preg_match('#/cms-component-preview/[^/]+/([^/]+)/#', (string) $screen->filterXPath('//*[@data-testid="cms-site-component-frame"]')->attr('src'), $found));

        return $found[1];
    }

    /** The token the layout gives the scripts of the screen. */
    private function scriptToken(Crawler $screen): string
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return (string) $meta->attr('content');
    }

    /**
     * Posts the values and reads the notices of the screen the answer leads to.
     *
     * @param array<string, mixed> $posted
     */
    private function postedTo(array $posted): Crawler
    {
        self::assertSame(302, $this->sendRequest('POST', $this->addUrl(RichTextSection::NAME), $posted));

        return $this->followTheRedirect();
    }

    /** The notices of a screen, as one text; of the last answer's redirect when none is given. */
    private function sayings(?Crawler $screen): string
    {
        $screen ??= $this->followTheRedirect();

        return implode(' ', $screen->filterXPath('//*[contains(@class, "cms-toast") or contains(@class, "alert")]')->each(static fn (Crawler $notice): string => $notice->text('')));
    }

    private function livePage(int $id): StoredPage
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $page;
    }

    /** @return list<Section> */
    private function draftSections(int $id, ?string $locale = null): array
    {
        return $this->adminPages()->draftDocument($this->livePage($id), $locale ?? $this->locale())->sections ?? [];
    }

    /** The HTML the page holds online in a language, none when nothing was published. */
    abstract protected function publishedHtml(int $pageId, string $locale): ?string;
}
