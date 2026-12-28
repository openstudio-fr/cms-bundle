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
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The content editor of a page (`/admin/cms/pages/{id}/content`), requested over HTTP through the whole kernel by an
 * administrator: what it shows, what each gesture writes into the draft, what is refused. It asserts on the
 * `data-testid` of the screen and on what the ports hold, selects by XPath, and holds no gesture of the generator
 * (a Symfony application serves none until step 7): Thelia (the layout of its back office) and a Symfony application
 * (the minimal layout of the bundle) play it. What only one host has stays in that host's own test.
 */
trait ContentScreenContract
{
    private const string CONTENT_PAGES = '/admin/cms/pages';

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

    /** The access of the administrator signed in is cut down to the view of the pages. */
    abstract protected function signInAsViewerOfPages(): void;

    /** The access of the administrator signed in is cut down to the view and the change of the pages, not their publication. */
    abstract protected function signInAsEditorOfPagesWithoutPublication(): void;

    /** The access of the administrator signed in is cut down to the view and the change of the pages and their publication, not the generator. */
    abstract protected function signInAsEditorOfPagesWithPublicationButNotTheGenerator(): void;

    /**
     * The host answers the generator from here on (its routes are served): Thelia always does, a Symfony application when
     * it runs the AI. Called before the page of the case is written.
     */
    abstract protected function startWithTheGeneratorServed(): void;

    /** The host has a generator, its routes served, and its AI cannot write a page. Called before the page of the case is written. */
    abstract protected function startWithAGeneratorThatCannotWriteAPage(): void;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function pageTypeWriter(): PageTypeWriter;

    abstract protected function adminPages(): CmsPageAdminRepository;

    abstract protected function generationHistory(): GenerationHistory;

    abstract protected function generatorSettingsHost(): GeneratorSettingsHost;

    abstract protected function generationTargets(): GenerationTargets;

    abstract protected function generationLedger(): GenerationLedger;

    /** The HTML the page holds online in the language of the editor, none when nothing was published. */
    abstract protected function publishedHtml(int $pageId): ?string;

    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> */
    abstract protected function activityLogged(): array;

    /**
     * The language of the editor first, then another active one.
     *
     * @return array{string, string}
     */
    abstract protected function twoLocales(): array;

    public function testTheEditorOfAPageWithoutContentOpensInTheLanguageEdited(): void
    {
        [, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Sans contenu', [], $other);

        $screen = $this->openScreen($this->contentUrl($id, $other));

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-page-content"]')->count(), 'The editor of the page.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-empty"]')->count(), 'A page holding nothing says so.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-sections"]')->count(), 'And lists no section.');
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-testid="cms-content-empty"]//*[@data-cms-add-open]')->count(), 'It offers to add a section by hand.');
        self::assertSame($other, $screen->filterXPath('//*[@data-cms-content]')->attr('data-cms-picker-locale'), 'The records the screen picks are named in the language edited.');
    }

    public function testTheEditorOfAPageWithSectionsShowsTheDraftOfTheLanguageEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Deux langues', [$this->intro('Le texte français')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Two languages'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The english text'), new Section('more', 'cms:richtext', ['html' => '<p>Other words.</p>'])]));

        $firstScreen = $this->openScreen($this->contentUrl($id, $first));
        $otherScreen = $this->openScreen($this->contentUrl($id, $other));

        self::assertSame(1, $firstScreen->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section]')->count());
        self::assertStringContainsString('Le texte français', $firstScreen->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->text(''));
        self::assertSame(2, $otherScreen->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section]')->count());
        self::assertStringContainsString('The english text', $otherScreen->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->text(''));
        self::assertSame(1, $otherScreen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->count(), 'The form of the section, by hand.');
        self::assertSame(0, $otherScreen->filterXPath('//*[@data-testid="cms-content-empty"]')->count());
        self::assertStringContainsString('edit_locale='.$other, (string) $otherScreen->filterXPath('//*[@data-testid="cms-content-back"]')->attr('href'), 'The way back to the list keeps the language.');
    }

    public function testASectionOfTheCoreIsAddedAtTheEndOfTheDraft(): void
    {
        $id = $this->givenContentPage('Ajout', [$this->intro('Avant')]);

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-add-cms:richtext'));

        self::assertSame(['intro', 'richtext'], $this->draftSectionIds($id));
        self::assertSame(['richtext'], $this->changedByTheLatestTurn($id), 'The turn by hand names the section it added.');
        self::assertStringContainsString('<h2>', (string) $this->draftSection($id, 'richtext')?->props['html'], 'The section holds the example of its component.');
        self::assertStringContainsString('data-cms-section="richtext"', (string) $this->draftHtml($id), 'The draft is drawn again with it.');
        self::assertSame($this->contentUrl($id), $this->lastLocation(), 'The editor comes back to its screen, in the language edited.');
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count(), 'The flash tells it.');
    }

    public function testASectionIsAddedToAPageHoldingNothing(): void
    {
        $id = $this->givenContentPage('Vide', []);

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-add-cms:richtext'));

        self::assertSame(['richtext'], $this->draftSectionIds($id));
    }

    public function testASectionIsEditedByHand(): void
    {
        $id = $this->givenContentPage('Édition', [$this->intro('Avant'), new Section('contact', 'cms:richtext', ['html' => '<p>Contact</p>'])]);
        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->form();
        $form['cms_section_intro[html]'] = '<h2>Après</h2><p>Un texte <strong>corrigé</strong>.</p>';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame('<h2>Après</h2><p>Un texte <strong>corrigé</strong>.</p>', $this->draftSection($id, 'intro')?->props['html']);
        self::assertSame('<p>Contact</p>', $this->draftSection($id, 'contact')?->props['html'], 'The other sections are kept.');
        self::assertSame(['intro'], $this->changedByTheLatestTurn($id), 'The turn by hand names the section it changed.');
        self::assertStringContainsString('Après', (string) $this->draftHtml($id), 'The draft is drawn again.');
        self::assertSame($this->contentUrl($id), $this->lastLocation());
        self::assertStringContainsString('Après', $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->text(''));
    }

    public function testASectionIsMovedDownThenUp(): void
    {
        $id = $this->givenContentPage('Ordre', [$this->intro('Un'), new Section('faq', 'cms:richtext', ['html' => '<h2>Deux</h2>']), new Section('end', 'cms:richtext', ['html' => '<h2>Trois</h2>'])]);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-section-move-up-intro"]')->count(), 'The first has nowhere to go up to.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-section-move-down-end"]')->count(), 'The last has nowhere to go down to.');
        self::assertSame(302, $this->postForm($screen, 'cms-section-move-down-intro'));
        self::assertSame(['faq', 'intro', 'end'], $this->draftSectionIds($id));
        self::assertSame([], $this->changedByTheLatestTurn($id), 'A section moved is not a section changed.');

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-section-move-up-end'));
        self::assertSame(['faq', 'end', 'intro'], $this->draftSectionIds($id));
    }

    public function testASectionIsDuplicatedRightAfterItself(): void
    {
        $id = $this->givenContentPage('Copie', [$this->intro('Le texte'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-section-duplicate-intro'));

        $ids = $this->draftSectionIds($id);
        self::assertCount(3, $ids);
        self::assertSame('intro', $ids[0]);
        self::assertSame('end', $ids[2], 'The copy comes right after the original.');
        self::assertSame([$ids[1]], $this->changedByTheLatestTurn($id), 'The turn by hand names the copy.');
        self::assertSame($this->draftSection($id, 'intro')?->props, $this->draftSection($id, $ids[1])?->props, 'It holds the same props.');
    }

    public function testASectionIsRemoved(): void
    {
        $id = $this->givenContentPage('Retrait', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-section-remove-intro'));

        self::assertSame(['end'], $this->draftSectionIds($id));
        self::assertSame(['intro'], $this->changedByTheLatestTurn($id), 'The turn by hand names the section it removed.');
        self::assertStringNotContainsString('Un texte', (string) $this->draftHtml($id));
        self::assertSame(0, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->count());
    }

    public function testAKeptDraftIsPutBackAndTheOneItReplacesIsKept(): void
    {
        $id = $this->givenContentPage('Brouillons', [$this->intro('Premier')]);
        $this->pageWriter()->keepDraft($id, $this->locale());
        $this->pageWriter()->saveContent($id, $this->locale(), new Document([new Section('second', 'cms:richtext', ['html' => '<p>Second</p>'])]));
        $kept = $this->pageWriter()->previousDrafts($id, $this->locale());
        self::assertCount(1, $kept);

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-previous-drafts"]')->count());

        self::assertSame(302, $this->postForm($screen, 'cms-content-restore-'.$kept[0]['id']));

        self::assertSame(['intro'], $this->draftSectionIds($id), 'The kept draft is the draft again.');
        self::assertCount(2, $this->pageWriter()->previousDrafts($id, $this->locale()), 'The draft it replaces is kept in its place, beside the one put back.');
        self::assertSame(1, $this->pageWriter()->previousDrafts($id, $this->locale())[0]['sections'], 'The latest kept is the draft that was replaced.');
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count());
    }

    public function testADraftThatIsNoLongerThereIsNotPutBack(): void
    {
        $id = $this->givenContentPage('Brouillon perdu', [$this->intro('Un')]);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, 'restore'), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen), 'revision' => '999999999']));

        self::assertSame(['intro'], $this->draftSectionIds($id));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), 'The screen says it is gone.');
    }

    public function testTheChangesAreUndoneThenRedone(): void
    {
        $id = $this->givenContentPage('Annuler', [$this->intro('Avant')]);
        $screen = $this->openScreen($this->contentUrl($id));
        self::assertNotNull($screen->filterXPath('//*[@data-testid="cms-content-undo"]//button')->attr('disabled'), 'Nothing is done on the screen yet.');
        self::assertNotNull($screen->filterXPath('//*[@data-testid="cms-content-redo"]//button')->attr('disabled'));

        $form = $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->form();
        $form['cms_section_intro[html]'] = '<h2>Après</h2>';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-section-duplicate-intro'));
        self::assertCount(2, $this->draftSectionIds($id));

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertNull($screen->filterXPath('//*[@data-testid="cms-content-undo"]//button')->attr('disabled'));
        self::assertSame(302, $this->postForm($screen, 'cms-content-undo'));
        self::assertSame(['intro'], $this->draftSectionIds($id), 'The duplication is undone.');
        self::assertStringContainsString('Après', (string) $this->draftSection($id, 'intro')?->props['html'], 'Not the edit before it.');

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-undo'));
        self::assertStringContainsString('Avant', (string) $this->draftSection($id, 'intro')?->props['html'], 'The edit is undone in its turn.');

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertNotNull($screen->filterXPath('//*[@data-testid="cms-content-undo"]//button')->attr('disabled'), 'Nothing left to undo.');
        self::assertNull($screen->filterXPath('//*[@data-testid="cms-content-redo"]//button')->attr('disabled'));
        self::assertSame(302, $this->postForm($screen, 'cms-content-redo'));
        self::assertStringContainsString('Après', (string) $this->draftSection($id, 'intro')?->props['html']);
        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-redo'));
        self::assertCount(2, $this->draftSectionIds($id), 'The duplication is made again.');
    }

    public function testUndoAndRedoAreRefusedWhenTheDraftChangedSinceTheScreenWasRead(): void
    {
        $id = $this->givenContentPage('Undo périmé', [$this->intro('Avant')]);
        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-section-duplicate-intro'));
        $screen = $this->openScreen($this->contentUrl($id));
        $this->pageWriter()->saveContent($id, $this->locale(), new Document([$this->intro('Other editor'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]));

        self::assertSame(302, $this->postForm($screen, 'cms-content-undo'));

        self::assertSame(['intro', 'end'], $this->draftSectionIds($id), 'The draft of the other editor is kept.');
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), 'The refusal is told.');
    }

    public function testUndoWithNothingToUndoWarnsAndChangesNothing(): void
    {
        $id = $this->givenContentPage('Rien', [$this->intro('Un')]);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, 'undo'), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen)]));

        self::assertSame(['intro'], $this->draftSectionIds($id));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-warning"]')->count(), 'Nothing to undo, told as a warning.');
    }

    public function testPublishingPutsTheDraftOnline(): void
    {
        $id = $this->givenContentPage('Publication', [$this->intro('En ligne')]);
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);
        self::assertSame(PageStatus::Draft, $this->adminPages()->statusOf($page, $this->locale()));
        $before = trim($this->openScreen($this->contentUrl($id))->filterXPath('//header[contains(@class, "cms-content__bar")]//span[contains(@class, "badge")]')->text(''));

        self::assertSame(302, $this->postForm($this->lastScreen(), 'cms-content-publish'));

        self::assertSame(PageStatus::Published, $this->adminPages()->statusOf($page, $this->locale()));
        self::assertSame($this->draftHtml($id), $this->publishedHtml($id), 'The published version holds the draft.');
        self::assertStringContainsString('En ligne', (string) $this->publishedHtml($id));
        $screen = $this->followTheRedirect();
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count());
        self::assertNotSame($before, trim($screen->filterXPath('//header[contains(@class, "cms-content__bar")]//span[contains(@class, "badge")]')->text('')), 'The label of the status changes.');
    }

    public function testPublishingAPageWithoutContentIsRefusedAndNothingGoesOnline(): void
    {
        $id = $this->givenContentPage('Rien à publier', []);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(302, $this->postForm($screen, 'cms-content-publish'));

        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);
        self::assertSame(PageStatus::Draft, $this->adminPages()->statusOf($page, $this->locale()));
        self::assertNull($this->publishedHtml($id));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count());
    }

    public function testAnEditInASecondLanguageLeavesTheDraftOfTheFirst(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Deux brouillons', [$this->intro('Le texte français')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Two drafts'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The english text')]));
        $form = $this->openScreen($this->contentUrl($id, $other))->filterXPath('//*[@data-testid="cms-section-edit-intro"]//form[@data-cms-section-form]')->form();
        $form['cms_section_intro[html]'] = '<h2>Corrected</h2>';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString('Corrected', (string) $this->draftSection($id, 'intro', $other)?->props['html']);
        self::assertStringContainsString('Le texte français', (string) $this->draftSection($id, 'intro', $first)?->props['html'], 'The draft of the first language is kept.');
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id, $other)), 'cms-section-remove-intro'));
        self::assertSame([], $this->draftSectionIds($id, $other));
        self::assertSame(['intro'], $this->draftSectionIds($id, $first));
    }

    public function testALanguageIsTiedToTheOneItWasWrittenFromThenFollowsIt(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Traduction', [$this->intro('Le texte')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Translation'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The text')]));

        $screen = $this->openScreen($this->contentUrl($id, $other));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-translation-attach"]')->count(), 'A language written by hand offers to follow another.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-translation"]')->count());

        $form = $screen->filterXPath('//*[@data-testid="cms-content-translation-attach"]//form')->form();
        $form['source'] = $first;
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        $after = $this->followTheRedirect();
        self::assertSame(1, $after->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count());
        self::assertSame(1, $after->filterXPath('//*[@data-testid="cms-content-translation-ok"]')->count(), 'The language is now up to date with its source.');
        self::assertSame(0, $after->filterXPath('//*[@data-testid="cms-content-translation-attach"]')->count());
    }

    public function testALanguageIsNotTiedToOneThatHoldsNoDraft(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Sans source', [$this->intro('The text')], $other);
        $screen = $this->openScreen($this->contentUrl($id, $other));

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-translation-attach"]')->count(), 'No other language holds a draft: nothing to follow.');
        self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, 'translation', $other), ['_token' => $this->tokenOfThePage($screen), 'source' => $first]));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count());
        self::assertSame(0, $this->lastScreen()->filterXPath('//*[@data-testid="cms-content-translation-ok"]')->count());
    }

    public function testALanguageIsNotTiedToItselfNorToOneTheSiteDoesNotHave(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Source fausse', [$this->intro('Le texte')], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Wrong source'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The text')]));

        foreach ([$other, 'xx_XX', ''] as $source) {
            $screen = $this->openScreen($this->contentUrl($id, $other));

            self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, 'translation', $other), ['_token' => $this->tokenOfThePage($screen), 'source' => $source]));
            self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), 'Source "'.$source.'" is refused.');
            self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="cms-content-translation-attach"]')->count(), 'Nothing was tied.');
        }
    }

    public function testAWriteFromAStaleScreenIsRefusedAndTheOtherDraftKept(): void
    {
        $id = $this->givenContentPage('Deux rédacteurs', [$this->intro('Avant')]);
        $screen = $this->openScreen($this->contentUrl($id));
        $this->pageWriter()->saveContent($id, $this->locale(), Document::richText('<h2>Version de l\'autre</h2>', 'intro'));

        self::assertSame(409, $this->postForm($screen, 'cms-section-remove-intro'));

        self::assertStringContainsString('Your change was not saved', $this->lastScreen()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->text(''), 'The screen again, with the refusal.');
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->count());
        self::assertStringContainsString('Version de l\'autre', (string) $this->draftSection($id, 'intro')?->props['html']);
    }

    public function testEveryWriteOfTheScreenIsRefusedWhenItPostsNoVersion(): void
    {
        $id = $this->givenContentPage('Sans version', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);
        $token = $this->tokenOfThePage($this->openScreen($this->contentUrl($id)));

        foreach (['remove' => ['section' => 'intro'], 'duplicate' => ['section' => 'intro'], 'move' => ['section' => 'end', 'direction' => 'up'], 'add' => ['component' => 'cms:richtext'], 'publish' => []] as $action => $values) {
            self::assertSame(409, $this->sendRequest('POST', $this->actionUrl($id, $action), ['_token' => $token, ...$values]), $action.' posts no version.');
        }

        self::assertSame(['intro', 'end'], $this->draftSectionIds($id));
        self::assertNull($this->publishedHtml($id));
    }

    public function testEveryLinkAndFormOfTheScreenCarriesTheLanguageEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Liens', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Links'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('One'), new Section('end', 'cms:richtext', ['html' => '<h2>End</h2>'])]));
        $this->pageWriter()->keepDraft($id, $other);
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('One'), new Section('end', 'cms:richtext', ['html' => '<h2>End again</h2>'])]));
        // The language the session remembers is the other one when the screen is requested.
        $this->openScreen($this->contentUrl($id, $first));

        $screen = $this->openScreen($this->contentUrl($id, $other));
        $addresses = $this->screenAddresses($screen);

        self::assertGreaterThan(8, \count($addresses), 'The screen has links and forms to check.');

        foreach ($addresses as $address) {
            $query = (string) parse_url($address, \PHP_URL_QUERY);
            parse_str($query, $parameters);
            self::assertSame($other, $parameters['edit_locale'] ?? null, $address.' names the language edited.');
        }

        foreach (['/content/update', '/content/remove', '/content/move', '/content/duplicate', '/content/add', '/content/restore', '/content/undo', '/content/redo', '/content/publish'] as $suffix) {
            self::assertNotEmpty(array_filter($addresses, static fn (string $address): bool => str_contains($address, $suffix)), 'The screen posts to '.$suffix.'.');
        }
    }

    public function testTheListTheEditorWasOpenedFromIsKeptByItsLinksAndItsAnswers(): void
    {
        $id = $this->givenContentPage('Retour', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);
        $url = $this->contentUrl($id).'&return='.rawurlencode('q=Retour');

        $screen = $this->openScreen($url);

        $addresses = $this->screenAddresses($screen);
        self::assertGreaterThan(8, \count($addresses));

        foreach ($addresses as $address) {
            parse_str((string) parse_url($address, \PHP_URL_QUERY), $parameters);
            self::assertSame('q=Retour', $parameters['return'] ?? null, $address.' keeps the list the editor came from.');
        }

        self::assertSame(302, $this->postForm($screen, 'cms-section-duplicate-intro'));
        self::assertStringContainsString('return=q%3DRetour', $this->lastLocation(), 'The answer goes back to the screen with the same list behind it.');
        self::assertStringContainsString('return=q%3DRetour', (string) $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-content-back"]')->attr('href'), 'The way back leads to the settings of the page, which lead to the list.');
    }

    public function testEveryGestureWritesInTheLanguageOfItsScreenWhateverTheLastScreenOpenedWas(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->givenContentPage('Langues', [$this->intro('Le texte'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])], $first);
        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Languages'));
        $this->pageWriter()->saveContent($id, $other, new Document([$this->intro('The text'), new Section('end', 'cms:richtext', ['html' => '<h2>End</h2>'])]));
        $gestures = [
            'cms-section-move-down-intro' => ['end', 'intro'],
            'cms-section-duplicate-intro' => null,
            'cms-content-add-cms:richtext' => null,
            'cms-section-remove-end' => null,
        ];

        foreach (array_keys($gestures) as $testid) {
            $screen = $this->openScreen($this->contentUrl($id, $other));
            // Another screen, in the other language, was opened since: a host that keeps the language in its session now holds the first.
            $this->openScreen($this->contentUrl($id, $first));
            $firstBefore = $this->draftSectionIds($id, $first);
            $form = $screen->filterXPath(\sprintf('//*[@data-testid="%s"]', $testid))->form();

            self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), $testid);

            self::assertSame($firstBefore, $this->draftSectionIds($id, $first), $testid.' left the first language alone.');
            self::assertStringContainsString('edit_locale='.$other, $this->lastLocation(), $testid.' answers in the language of its screen.');
        }

        self::assertNotSame(['intro', 'end'], $this->draftSectionIds($id, $other));
        self::assertSame(['intro', 'end'], $this->draftSectionIds($id, $first));
    }

    public function testThePanelShowsTheThreadSinceTheLatestBriefThenTheSectionsThenTheDrafts(): void
    {
        $id = $this->givenContentPage('Fil', [$this->intro('Un texte.'), new Section('contact', 'cms:richtext', ['html' => '<h2>Contact</h2><p>Écrire.</p>'])]);
        $target = $this->generationTargets()->forPage($id, $this->locale());
        $turn = fn (string $kind, string $status, ?array $brief, ?string $reply = null, array $changed = [], ?string $stopReason = null): int => $this->generationLedger()->add(new LedgerValues(
            targetType: $target->type,
            targetId: $target->id,
            locale: $this->locale(),
            kind: $kind,
            status: $status,
            prompt: GenerationHistory::KIND_MANUAL === $kind ? 'Section "contact" edited by hand.' : 'prompt',
            brief: null === $brief ? null : json_encode($brief, \JSON_THROW_ON_ERROR),
            stopReason: $stopReason,
            reply: $reply,
            changedSections: [] === $changed ? null : json_encode($changed, \JSON_THROW_ON_ERROR),
        ));
        $turn(GenerationRequest::KIND_BRIEF, GenerationHistory::STATUS_DONE, ['text' => 'Un ancien brief.']);
        $brief = $turn(GenerationRequest::KIND_BRIEF, GenerationHistory::STATUS_DONE, ['text' => 'Une page qui présente l’atelier.', 'tone' => 'chaleureux', 'audience' => null], 'J’ai écrit la page en deux sections.', ['intro', 'contact']);
        $byHand = $turn(GenerationHistory::KIND_MANUAL, GenerationHistory::STATUS_DONE, null, null, ['contact']);
        $section = $turn(GenerationRequest::KIND_SECTION, GenerationHistory::STATUS_DONE, ['text' => 'Plus court.', 'section' => 'intro'], null, ['intro']);
        $refused = $turn(GenerationRequest::KIND_REVISION, GenerationHistory::STATUS_REFUSED, ['text' => 'Mets les tarifs en tableau.'], stopReason: 'refusal');

        $screen = $this->openScreen($this->contentUrl($id));
        $thread = $screen->filterXPath('//*[@data-testid="cms-content-thread"]');

        self::assertSame(
            [$brief, $byHand, $section, $refused],
            $thread->filterXPath('.//li[starts-with(@data-testid, "cms-thread-turn-")]')->each(static fn (Crawler $turn): int => (int) substr((string) $turn->attr('data-testid'), \strlen('cms-thread-turn-'))),
            'The turns since the latest brief that wrote a draft, oldest first: the brief before it is not shown.',
        );
        self::assertSame('Une page qui présente l’atelier.', $thread->filterXPath('.//*[@data-testid="cms-content-brief-recall"]')->text(), 'The thread opens on the brief.');
        self::assertStringContainsString('chaleureux', $thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-turn-%d"]', $brief))->text(), 'with its tone.');
        self::assertSame('J’ai écrit la page en deux sections.', trim($thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-reply-%d"]/p', $brief))->text()), 'What the model told the editor follows.');
        self::assertSame(['intro', 'contact'], $thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-changed-%d"]//button', $brief))->each(static fn (Crawler $button): string => (string) $button->attr('data-cms-show-section')), 'with the sections the turn changed, each shown in the preview from there.');
        self::assertSame(['contact'], $thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-turn-%d"]//button', $byHand))->each(static fn (Crawler $button): string => (string) $button->attr('data-cms-show-section')), 'A change by hand is a note that names its section.');
        self::assertStringContainsString('Intro', $thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-turn-%d"]//*[contains(@class, "cms-thread__chip")]', $section))->text(), 'A request on a section names it.');
        self::assertNotSame('', trim($thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-reply-%d"]/p', $section))->text()), 'A turn done without a reply still says it was done.');
        self::assertStringContainsString('declined', $thread->filterXPath(\sprintf('.//*[@data-testid="cms-thread-reply-%d"]', $refused))->text(), 'A turn that wrote nothing says why.');

        self::assertSame(['thread', 'sections', 'drafts'], $screen->filterXPath('//*[@role="tablist"]/*[@role="tab"]')->each(static fn (Crawler $tab): string => (string) $tab->attr('data-cms-tab')), 'The panel has three tabs.');
        self::assertSame('3', $screen->filterXPath('//*[@data-testid="cms-content-tab-thread"]/span')->text(''), 'The thread counts the requests, not the changes by hand.');
        self::assertSame('2', $screen->filterXPath('//*[@data-testid="cms-content-tab-sections"]/span')->text(''));
        self::assertSame(1, $screen->filterXPath('//*[@data-cms-pane="sections"]//*[@data-testid="cms-content-sections"]')->count(), 'The sections are a tab of their own.');
        self::assertSame(1, $screen->filterXPath('//*[@data-cms-pane="drafts"][@hidden]')->count(), 'Only one tab is shown at a time.');
    }

    public function testAPageThatDoesNotExistHasNoEditor(): void
    {
        $id = $this->givenContentPage('Pour le jeton', [$this->intro('Un')]);
        $token = $this->tokenOfThePage($this->openScreen($this->contentUrl($id)));

        self::assertSame(404, $this->sendRequest('GET', $this->contentUrl(999999999)));

        foreach (['update', 'remove', 'move', 'duplicate', 'add', 'restore', 'translation', 'undo', 'redo', 'publish'] as $action) {
            self::assertSame(404, $this->sendRequest('POST', $this->actionUrl(999999999, $action), ['_token' => $token]), $action);
        }
    }

    public function testAPageInTheBinHasNoEditor(): void
    {
        $id = $this->givenContentPage('Dans la corbeille', [$this->intro('Un')]);
        $token = $this->tokenOfThePage($this->openScreen($this->contentUrl($id)));
        $this->pageWriter()->moveToTrash($id);

        self::assertSame(404, $this->sendRequest('GET', $this->contentUrl($id)));
        self::assertSame(404, $this->sendRequest('POST', $this->actionUrl($id, 'add'), ['_token' => $token, 'draft_version' => '1']));
    }

    public function testASectionThatIsNotThereIsRefusedAndTheDraftKept(): void
    {
        $id = $this->givenContentPage('Section absente', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);

        foreach (['remove' => ['section' => 'gone'], 'duplicate' => ['section' => 'gone'], 'move' => ['section' => 'gone', 'direction' => 'up'], 'update' => ['cms_section_gone' => ['section' => 'gone', 'html' => 'X']]] as $action => $values) {
            $screen = $this->openScreen($this->contentUrl($id));

            self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, $action), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen), ...$values]), $action);
            self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), $action.' says the section is not there.');
        }

        self::assertSame(['intro', 'end'], $this->draftSectionIds($id));
        self::assertStringContainsString('<p>Un</p>', (string) $this->draftSection($id, 'intro')?->props['html']);
    }

    public function testAGestureOnAPageThatHoldsNothingSaysThereIsNothingToChange(): void
    {
        $id = $this->givenContentPage('Rien à changer', []);

        foreach (['remove' => ['section' => 'intro'], 'duplicate' => ['section' => 'intro'], 'move' => ['section' => 'intro', 'direction' => 'up'], 'update' => ['cms_section_intro' => ['section' => 'intro', 'html' => 'X']]] as $action => $values) {
            $screen = $this->openScreen($this->contentUrl($id));

            self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, $action), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen), ...$values]), $action);
            self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), $action.' says there is nothing to change.');
        }

        self::assertSame([], $this->draftSectionIds($id));
    }

    public function testAComponentTheSiteDoesNotKnowIsNotAdded(): void
    {
        $id = $this->givenContentPage('Composant inconnu', [$this->intro('Un')]);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(302, $this->sendRequest('POST', $this->actionUrl($id, 'add'), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen), 'component' => 'cms:nothing-like-it']));

        self::assertSame(['intro'], $this->draftSectionIds($id));
        self::assertSame(1, $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count());
    }

    public function testSeeingTheEditorIsNotTheRightToChangeTheContent(): void
    {
        $id = $this->givenContentPage('Lecture seule', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);
        $this->pageWriter()->keepDraft($id, $this->locale());
        $this->signInAsViewerOfPages();

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="intro"]')->count(), 'The viewer reads the sections.');

        foreach (['cms-section-edit-intro', 'cms-section-remove-intro', 'cms-section-duplicate-intro', 'cms-section-move-down-intro', 'cms-content-add', 'cms-content-publish', 'cms-content-previous-drafts', 'cms-content-translation-attach'] as $testid) {
            self::assertSame(0, $screen->filterXPath(\sprintf('//*[@data-testid="%s"]', $testid))->count(), $testid.' is not drawn for who may not change.');
        }

        $token = $this->scriptToken($screen);
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token];

        foreach (['update' => ['cms_section_intro' => ['section' => 'intro', 'html' => '<h2>Refused</h2>']], 'remove' => ['section' => 'intro'], 'move' => ['section' => 'end', 'direction' => 'up'], 'duplicate' => ['section' => 'intro'], 'add' => ['component' => 'cms:richtext'], 'restore' => ['revision' => '1'], 'translation' => ['source' => $this->twoLocales()[1]], 'undo' => [], 'redo' => [], 'publish' => []] as $action => $values) {
            self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, $action), ['draft_version' => '1', ...$values], $server), $action.' is refused to a viewer.');
        }

        self::assertSame(['intro', 'end'], $this->draftSectionIds($id));
        self::assertNull($this->publishedHtml($id));
    }

    public function testPublishingIsARightOfItsOwn(): void
    {
        $id = $this->givenContentPage('Droit de publier', [$this->intro('Un')]);
        $this->signInAsEditorOfPagesWithoutPublication();

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-section-edit-intro"]')->count(), 'Who may change edits.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-publish"]')->count(), 'No button to publish for who may not.');

        self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, 'publish'), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => $this->versionOf($screen)]));
        self::assertNull($this->publishedHtml($id));
        self::assertSame(302, $this->postForm($screen, 'cms-section-duplicate-intro'), 'Changing is still allowed.');
    }

    public function testTheNoticeOfAProfileWithoutTheGeneratorPromisesPublicationOnlyToWhoMayPublish(): void
    {
        $this->startWithTheGeneratorServed();
        $id = $this->givenContentPage('Avis', [$this->intro('Un')]);

        $this->signInAsEditorOfPagesWithoutPublication();
        $notice = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-no-right"]');
        self::assertSame(1, $notice->count(), 'A profile that may not ask the generator is told so.');
        self::assertStringNotContainsStringIgnoringCase('publi', $notice->text(''), 'It is not told it may publish: it may not.');
        $withoutPublication = trim($notice->text(''));

        $this->signInAsEditorOfPagesWithPublicationButNotTheGenerator();
        $notice = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-no-right"]');
        self::assertSame(1, $notice->count(), 'So is a profile that may publish.');
        self::assertStringContainsStringIgnoringCase('publi', $notice->text(''), 'And it is told it may still publish.');
        self::assertNotSame($withoutPublication, trim($notice->text('')), 'The two sentences differ.');
    }

    public function testWhereTheAiCannotWriteTheThreadSaysWhyAndLeadsToTheSections(): void
    {
        $this->startWithAGeneratorThatCannotWriteAPage();
        $id = $this->givenContentPage('Sans modèle', [$this->intro('Un')]);

        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame('sections', $this->openedTab($screen), 'The screen opens on what can be done.');
        $reason = $screen->filterXPath('//*[@data-cms-pane="thread"]//*[@data-testid="cms-thread-closed-reason"]');
        self::assertSame(1, $reason->count(), 'The thread says the AI cannot write.');
        $reasons = $this->generatorSettingsHost()->unavailableReasons();
        self::assertNotSame([], $reasons);
        self::assertStringContainsString($reasons[0], $reason->text(), 'With the reason the settings give.');
        self::assertSame('sections', $screen->filterXPath('//*[@data-testid="cms-thread-closed-sections"]')->attr('data-cms-tab-open'), 'A button leads to the sections.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-start"]')->count(), 'No brief is promised without its button.');

        self::assertSame(302, $this->postForm($screen, 'cms-section-duplicate-intro'), 'The draft is changed by hand.');
        $screen = $this->openScreen($this->contentUrl($id));
        self::assertGreaterThan(0, $screen->filterXPath('//li[starts-with(@data-testid, "cms-thread-turn-")]')->count(), 'The thread keeps the change.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-start"]')->count(), 'And still promises no brief.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-thread-closed"]')->count());
    }

    public function testAPageWithoutContentPromisesNoBriefWhereTheAiCannotWrite(): void
    {
        $this->startWithAGeneratorThatCannotWriteAPage();
        $id = $this->givenContentPage('Vide sans modèle', []);

        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame('thread', $this->openedTab($screen), 'No section to go to: the thread says what to do.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-thread-closed-reason"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-closed-sections"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-add-open"]')->count(), 'A section is added by hand.');
    }

    public function testAProfileWithoutTheGeneratorIsLedToTheSectionsAndPromisedNoBrief(): void
    {
        $this->startWithTheGeneratorServed();
        $id = $this->givenContentPage('Sans droit', [$this->intro('Un')]);
        $empty = $this->givenContentPage('Sans droit ni contenu', []);
        $this->signInAsEditorOfPagesWithPublicationButNotTheGenerator();

        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame('sections', $this->openedTab($screen));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-thread-closed-sections"]')->count(), 'The same way out.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-closed-reason"]')->count(), 'The AI is not what is missing: the notice of the profile says it.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-start"] | //*[@data-testid="cms-content-brief-open"]')->count(), 'No brief is promised, nor its button drawn.');
        self::assertStringNotContainsStringIgnoringCase('brief', $this->openScreen($this->contentUrl($empty))->filterXPath('//*[@data-testid="cms-content-empty"]')->text(), 'Nor on a page without content.');
    }

    public function testWhereTheAiCanWriteTheScreenOpensOnTheThreadAndItsBrief(): void
    {
        $this->startWithTheGeneratorServed();
        $id = $this->givenContentPage('Avec modèle', [$this->intro('Un')]);

        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame('thread', $this->openedTab($screen));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-thread-start"]//*[@data-testid="cms-content-brief-open"]')->count(), 'The brief and its button.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-change"]')->count(), 'The input of the thread.');
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-thread-closed"]')->count(), 'Nothing says the AI is missing.');
    }

    public function testTheFieldsOfTheTemplateAreSavedFromTheContentScreen(): void
    {
        $id = $this->givenAPageWithFields();
        [$locale, $other] = $this->twoLocales();

        $screen = $this->openScreen($this->contentUrl($id));
        self::assertSame(1, $screen->filterXPath('//*[@data-cms-tab="fields"]')->count(), 'The fields have their tab.');
        self::assertNotSame('fields', $this->openedTab($screen), 'It is not the one the screen opens on.');

        self::assertSame(302, $this->saveFieldsOf($screen, ['servings' => '4', 'hint' => 'Au four']));

        $values = $this->fieldsShown($this->followTheRedirect());
        self::assertSame(['servings' => '4', 'hint' => 'Au four'], $values, 'The screen shows what was saved.');
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="cms-builder-flash-success"]')->count());
        self::assertSame('4', $this->openScreen(\sprintf('/admin/cms/pages/%d?edit_locale=%s', $id, $locale))->filterXPath('//input[@name="cms_page[fields][servings]"]')->attr('value'), 'The settings of the page hold the same value.');
        self::assertSame(['intro'], $this->draftSectionIds($id), 'The draft is untouched.');

        $this->pageWriter()->saveDraft($id, $other, new PageDraft(title: 'Recipe'));
        self::assertSame(['servings' => '4', 'hint' => ''], $this->fieldsShown($this->openScreen($this->contentUrl($id, $other))), 'A value written for a language stays in it, the others are shared.');
    }

    public function testAValueItsFieldRefusesComesBackInTheFormAndIsNotSaved(): void
    {
        $id = $this->givenAPageWithFields();

        self::assertSame(422, $this->saveFieldsOf($this->openScreen($this->contentUrl($id)), ['servings' => '0', 'hint' => 'Tapé']));

        $refused = $this->lastScreen();
        self::assertSame('fields', $this->openedTab($refused));
        self::assertSame(['servings' => '0', 'hint' => 'Tapé'], $this->fieldsShown($refused), 'What was typed is kept.');
        self::assertStringContainsString('Personnes', $refused->filterXPath('//*[@data-testid="cms-content-fields"]//*[contains(@class, "alert") or contains(@class, "invalid-feedback") or self::ul]')->text(''), 'The field to correct is named.');
        self::assertSame(['servings' => '', 'hint' => ''], $this->fieldsShown($this->openScreen($this->contentUrl($id))), 'Nothing was saved.');
    }

    public function testAPublicationRefusedForAnEmptyFieldOpensTheFieldsOnIt(): void
    {
        $id = $this->givenAPageWithFields();

        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-publish'));
        $screen = $this->followTheRedirect();

        self::assertNull($this->publishedHtml($id));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-builder-flash-danger"]')->count(), 'The refusal is told.');
        self::assertSame('fields', $this->openedTab($screen));
        self::assertSame(['cms_page_fields[servings]'], $screen->filterXPath('//*[@autofocus]')->each(static fn (Crawler $field): string => (string) $field->attr('name')), 'The empty field takes the focus.');

        self::assertSame(302, $this->saveFieldsOf($screen, ['servings' => '2']));
        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-publish'));
        self::assertNotNull($this->publishedHtml($id), 'Filled in, the page goes online.');
    }

    public function testAPageWhoseTemplateHasNoFieldHasNoTabForThem(): void
    {
        $id = $this->givenContentPage('Sans champ', [$this->intro('Un')]);
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame(0, $screen->filterXPath('//*[@data-cms-tab="fields"] | //*[@data-testid="cms-content-fields"]')->count());
        self::assertSame(404, $this->sendRequest('POST', $this->actionUrl($id, 'fields'), ['_token' => $this->tokenOfThePage($screen), 'cms_page_fields' => ['servings' => '4']]));
    }

    public function testTheFieldsAreReadButNotChangedWithoutTheRightToChangePages(): void
    {
        $id = $this->givenAPageWithFields();
        self::assertSame(302, $this->saveFieldsOf($this->openScreen($this->contentUrl($id)), ['servings' => '4']));
        $token = $this->tokenOfThePage($this->openScreen($this->contentUrl($id)));
        self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, 'fields'), ['cms_page_fields' => ['servings' => '5']], ['HTTP_SEC_FETCH_SITE' => 'same-origin']), 'Without the token.');

        $this->signInAsViewerOfPages();
        $screen = $this->openScreen($this->contentUrl($id));

        self::assertSame('4', $this->fieldsShown($screen)['servings']);
        self::assertSame(2, $screen->filterXPath('//*[starts-with(@name, "cms_page_fields[")][@disabled]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-fields-save"]')->count());
        self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, 'fields'), ['_token' => $token, 'cms_page_fields' => ['servings' => '5']]));
        self::assertSame('4', $this->fieldsShown($this->openScreen($this->contentUrl($id)))['servings']);
    }

    public function testEveryWriteWithoutTheTokenOfTheScreensIsRefused(): void
    {
        $id = $this->givenContentPage('Sans jeton', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);
        $screen = $this->openScreen($this->contentUrl($id));
        $version = $this->versionOf($screen);

        foreach (['update' => ['cms_section_intro' => ['section' => 'intro', 'html' => '<h2>X</h2>']], 'remove' => ['section' => 'intro'], 'move' => ['section' => 'end', 'direction' => 'up'], 'duplicate' => ['section' => 'intro'], 'add' => ['component' => 'cms:richtext'], 'restore' => ['revision' => '1'], 'translation' => ['source' => $this->twoLocales()[1]], 'undo' => [], 'redo' => [], 'publish' => []] as $action => $values) {
            self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, $action), ['draft_version' => $version, ...$values], ['HTTP_SEC_FETCH_SITE' => 'same-origin']), $action.' without the token.');
            self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, $action), ['_token' => 'forged', 'draft_version' => $version, ...$values], ['HTTP_SEC_FETCH_SITE' => 'same-origin']), $action.' with a forged token.');
        }

        self::assertSame(['intro', 'end'], $this->draftSectionIds($id));
        self::assertNull($this->publishedHtml($id));
    }

    public function testEveryGestureIsLoggedInTheActivityLog(): void
    {
        $id = $this->givenContentPage('Journal', [$this->intro('Un'), new Section('end', 'cms:richtext', ['html' => '<h2>Fin</h2>'])]);
        $this->beginActivityLog();

        $gestures = ['cms-section-duplicate-intro', 'cms-section-move-down-intro', 'cms-content-add-cms:richtext', 'cms-section-remove-end', 'cms-content-undo', 'cms-content-redo'];

        foreach ($gestures as $testid) {
            $before = \count($this->activityLogged());

            self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), $testid), $testid);

            $entries = \array_slice($this->activityLogged(), $before);
            self::assertNotEmpty($entries, $testid.' is not logged.');
            self::assertSame('UPDATE', $entries[0]['action'], $testid);
            self::assertStringContainsString('#'.$id.' content edited in '.$this->locale(), $entries[0]['message'], $testid);
            self::assertSame('admin.cms.page', $entries[0]['resource'], $testid);
        }

        $before = \count($this->activityLogged());
        self::assertSame(302, $this->postForm($this->openScreen($this->contentUrl($id)), 'cms-content-publish'));
        $entries = \array_slice($this->activityLogged(), $before);
        self::assertSame('PUBLISH', $entries[0]['action'] ?? null, 'The publication is logged.');
        self::assertStringContainsString('#'.$id, $entries[0]['message']);
    }

    public function testAGestureRefusedIsNotLogged(): void
    {
        $id = $this->givenContentPage('Pas de journal', [$this->intro('Un')]);
        $screen = $this->openScreen($this->contentUrl($id));
        $this->beginActivityLog();

        self::assertSame(403, $this->sendRequest('POST', $this->actionUrl($id, 'remove'), ['draft_version' => $this->versionOf($screen), 'section' => 'intro'], ['HTTP_SEC_FETCH_SITE' => 'same-origin']));
        $this->pageWriter()->keepDraft($id, $this->locale());
        self::assertSame(409, $this->sendRequest('POST', $this->actionUrl($id, 'remove'), ['_token' => $this->tokenOfThePage($screen), 'draft_version' => '0', 'section' => 'intro']));

        self::assertSame([], array_filter($this->activityLogged(), static fn (array $entry): bool => str_contains($entry['message'], 'content edited')));
    }

    /**
     * @param list<Section> $sections
     */
    private function givenContentPage(string $title, array $sections, ?string $locale = null): int
    {
        $locale ??= $this->locale();
        $id = $this->pageWriter()->saveDraft(null, $locale, new PageDraft(title: $title));

        if ([] !== $sections) {
            $this->pageWriter()->saveContent($id, $locale, new Document($sections));
        }

        return $id;
    }

    /** A page of a template with a number every publication needs and a text of each language. */
    private function givenAPageWithFields(): int
    {
        $this->pageTypeWriter()->add('recipe-content');
        $this->pageTypeWriter()->saveField('recipe-content', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes', 'required' => true, 'min' => 1]);
        $this->pageTypeWriter()->saveField('recipe-content', null, $this->locale(), ['code' => 'hint', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: 'Recette'), new PageForm(pageType: 'recipe-content'));
        $this->pageWriter()->saveContent($id, $this->locale(), new Document([$this->intro('Un')]));

        return $id;
    }

    /**
     * @param array<string, string> $values
     */
    private function saveFieldsOf(Crawler $screen, array $values): int
    {
        $form = $screen->filterXPath('//*[@data-testid="cms-content-fields-save"]')->form();

        foreach ($values as $code => $value) {
            $form[\sprintf('cms_page_fields[%s]', $code)] = $value;
        }

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    /**
     * @return array<string, string>
     */
    private function fieldsShown(Crawler $screen): array
    {
        $values = [];

        foreach (['servings', 'hint'] as $code) {
            $values[$code] = (string) $screen->filterXPath(\sprintf('//input[@name="cms_page_fields[%s]"]', $code))->attr('value');
        }

        return $values;
    }

    private function openedTab(Crawler $screen): ?string
    {
        return $screen->filterXPath('//*[@data-cms-tab][@aria-selected="true"]')->attr('data-cms-tab');
    }

    private function intro(string $text): Section
    {
        return new Section('intro', 'cms:richtext', ['html' => \sprintf('<h2>Intro</h2><p>%s</p>', $text)]);
    }

    private function contentUrl(int $id, ?string $locale = null): string
    {
        return \sprintf('%s/%d/content?edit_locale=%s', self::CONTENT_PAGES, $id, $locale ?? $this->locale());
    }

    private function actionUrl(int $id, string $action, ?string $locale = null): string
    {
        return \sprintf('%s/%d/content/%s?edit_locale=%s', self::CONTENT_PAGES, $id, $action, $locale ?? $this->locale());
    }

    /**
     * The addresses of the screen inside the CMS, the links and the forms; not the help, which opens in a tab of its own,
     * nor the language switcher, whose links name each language.
     *
     * @return list<string>
     */
    private function screenAddresses(Crawler $screen): array
    {
        $addresses = [
            ...$screen->filterXPath('//a[starts-with(@href, "/admin/cms/")][not(ancestor::*[@data-testid="cms-language-switcher" or @data-testid="bo-language-switcher"])]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            ...$screen->filterXPath('//form[starts-with(@action, "/admin/cms/")]')->each(static fn (Crawler $form): string => (string) $form->attr('action')),
        ];

        return array_values(array_filter($addresses, static fn (string $address): bool => !str_starts_with($address, '/admin/cms/documentation')));
    }

    /** Posts the form of the screen that carries the testid, as its button does. */
    private function postForm(Crawler $screen, string $testid): int
    {
        $form = $screen->filterXPath(\sprintf('//*[@data-testid="%s"]', $testid));
        self::assertSame(1, $form->count(), \sprintf('The screen has no %s.', $testid));
        $form = $form->form();

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    /** The token the forms of the screen carry. */
    private function tokenOfThePage(Crawler $screen): string
    {
        $token = $screen->filterXPath('//form[starts-with(@action, "/admin/cms/pages/")]//input[@name="_token"]');
        self::assertGreaterThan(0, $token->count(), 'The screen carries forms with a token.');

        return (string) $token->attr('value');
    }

    /** The token the layout gives the scripts of the screen. */
    private function scriptToken(Crawler $screen): string
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return (string) $meta->attr('content');
    }

    private function versionOf(Crawler $screen): string
    {
        $field = $screen->filterXPath('//input[@name="draft_version"]');
        self::assertGreaterThan(0, $field->count(), 'The screen posts a version of the draft.');

        return (string) $field->attr('value');
    }

    private function draftSection(int $id, string $section, ?string $locale = null): ?Section
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $this->adminPages()->draftDocument($page, $locale ?? $this->locale())?->section($section);
    }

    /**
     * The sections the latest turn of the thread of the page changed.
     *
     * @return list<string>
     */
    private function changedByTheLatestTurn(int $id): array
    {
        $turns = $this->generationHistory()->thread($this->generationTargets()->forPage($id, $this->locale()), $this->locale())->turns;
        self::assertNotSame([], $turns, 'The change by hand is a turn of the thread.');

        return $turns[\count($turns) - 1]->changedSections;
    }

    /** @return list<string> */
    private function draftSectionIds(int $id, ?string $locale = null): array
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return array_map(static fn (Section $section): string => $section->id, $this->adminPages()->draftDocument($page, $locale ?? $this->locale())->sections ?? []);
    }

    private function draftHtml(int $id): ?string
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $this->adminPages()->draftHtml($page, $this->locale());
    }
}
