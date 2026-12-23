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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Component\ComponentPrompt;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The screens of the generator of a page (lot 7D), requested over HTTP through the whole kernel by an administrator,
 * against a model whose answers the test gives: a page written from a brief, changed, a section written again, a
 * language written from another, a component asked then kept on the page and for the whole site, a text written from
 * a brief beside a field and read back by the id of its call. Every route refuses an administrator without the right
 * to generate and a request without the token of the screens, before any call. Thelia (the layout of its back office)
 * and a Symfony application that runs the AI play it.
 */
trait GenerationScreensContract
{
    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * A request sent as a script or a form of the same site would; the status of the answer.
     *
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastLocation(): string;

    abstract protected function lastBody(): string;

    /** The access of the administrator signed in is cut down to the view and the change of the pages: no generator. */
    abstract protected function signInWithoutTheGenerator(): void;

    /** The administrator signed in holds every right of the product at every level, but this one. */
    abstract protected function signInWithEveryRightBut(string $right): void;

    /** What the model answers to the next calls, in order, each a text. */
    abstract protected function modelAnswers(string ...$texts): void;

    /** How many calls reached the model since the test began. */
    abstract protected function callsToTheModel(): int;

    /** The last message of the user the model was sent by the latest call: the prompt of the request. */
    abstract protected function latestPromptToTheModel(): string;

    /** The back office of the administrator signed in is shown in this language from here on. */
    abstract protected function readTheBackOfficeIn(string $locale): void;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function adminPages(): CmsPageAdminRepository;

    abstract protected function siteComponents(): SiteComponentRepository;

    /** The language of the editor. */
    abstract protected function locale(): string;

    /**
     * The language of the editor first, then another active one.
     *
     * @return array{string, string}
     */
    abstract protected function twoLocales(): array;

    public function testABriefWritesTheDraftOfThePage(): void
    {
        $id = $this->givenAPage('Nos services', []);
        $this->modelAnswers(self::document('<h2>Nos services</h2><p>Ce que nous faisons.</p>'));

        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-brief"]//form[@data-cms-generate]');
        self::assertSame(1, $form->count(), 'The screen offers the brief.');
        $form = $form->form();
        $form['cms_brief[text]'] = 'Une page qui présente nos services.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertMatchesRegularExpression(\sprintf('#^(https?://[^/]+)?/admin/cms/pages/%d/content\?.*done=\d+#', $id), $this->lastLocation(), 'The screen is opened again on the outcome.');
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>Ce que nous faisons.</p>', (string) $this->draftHtml($id), 'The draft is what the model wrote.');
    }

    public function testTheInputOfTheThreadIsOneFrameThatNamesWhatIsSent(): void
    {
        $empty = $this->givenAPage('Cadre vide', []);
        $written = $this->givenAPage('Cadre', [self::content('<h2>Cadre</h2><p>Avant.</p>')]);

        foreach ([[$empty, 'cms-content-brief', 'cms_brief', 'Your brief'], [$written, 'cms-content-change', 'cms_change', 'Change the whole page']] as [$id, $testId, $name, $title]) {
            $screen = $this->openScreen($this->contentUrl($id));
            $frame = $screen->filterXPath(\sprintf('//*[@data-cms-panel-body]/*[@data-testid="%s"]/form[@data-cms-thread-form]', $testId));
            self::assertSame(1, $frame->count(), 'The input scrolls with the thread, right under its last answer.');

            $text = $frame->filterXPath(\sprintf('.//textarea[@name="%s[text]"]', $name));
            $label = $frame->filterXPath(\sprintf('.//label[@for="%s"]', $text->attr('id')));
            self::assertSame($title, trim($label->text()), 'The label of the text says what is sent.');
            self::assertStringNotContainsString('visually-hidden', (string) $label->attr('class'), 'and is on screen.');

            $file = $frame->filterXPath(\sprintf('.//input[@type="file"][@name="%s[reference]"]', $name));
            self::assertSame(1, $file->count(), 'The file is joined from the frame.');
            self::assertSame('Join a file', trim($frame->filterXPath(\sprintf('.//label[@for="%s"]', $file->attr('id')))->text()), 'by an action that names it,');
            self::assertSame(0, $frame->filterXPath('.//details')->count(), 'with nothing to unfold first.');
            self::assertNotNull($frame->filterXPath('.//*[@data-cms-joined]')->attr('hidden'), 'No file is named before one is joined.');
            self::assertSame(1, $frame->filterXPath('.//button[@type="submit"]')->count(), 'It is sent from the frame.');
        }

        $labels = json_decode((string) $screen->filterXPath('//*[@data-cms-content-labels]')->attr('data-cms-content-labels'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($labels);
        self::assertNotSame('', trim((string) ($labels['author'] ?? '')), 'The message just sent is signed as its turn will be.');
        self::assertStringContainsString('%section%', (string) ($labels['aimTitle'] ?? ''), 'The title names the section once one is aimed at.');
    }

    public function testAChangeWritesTheDraftAgain(): void
    {
        $id = $this->givenAPage('Révision', [self::content('<h2>Révision</h2><p>Avant.</p>')]);
        $this->modelAnswers(self::document('<h2>Révision</h2><p>Après.</p>'));

        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-change"]//form')->form();
        $form['cms_change[text]'] = 'Dire Après.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>Après.</p>', (string) $this->draftHtml($id));
    }

    public function testTheEditorIsAnsweredInTheLanguageOfTheBackOfficeAndThePageWrittenInItsOwn(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->givenAPage('Langues', [self::content('<h2>Langues</h2><p>Avant.</p>')]);
        $this->pageWriter()->saveContent($id, $second, new Document([self::content('<h2>Languages</h2><p>Before.</p>')]));

        foreach ([[$first, $second], [$second, $first]] as [$backOffice, $edited]) {
            $this->readTheBackOfficeIn($backOffice);
            $this->modelAnswers(self::document('<h2>Langues</h2><p>Après.</p>'));
            $form = $this->openScreen($this->contentUrl($id, $edited))->filterXPath('//*[@data-testid="cms-content-change"]//form')->form();
            $form['cms_change[text]'] = 'Dire Après.';

            self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

            $prompt = $this->latestPromptToTheModel();
            self::assertMatchesRegularExpression('/^- Language of the page: .*\(`'.$edited.'`\)/m', $prompt, 'The page is written in the language edited.');
            self::assertMatchesRegularExpression('/^- Language of the editor: .*\(`'.$backOffice.'`\)/m', $prompt, 'The editor is answered in the language of the back office.');
        }
    }

    public function testOneSectionIsWrittenAgainByItsOwnForm(): void
    {
        $id = $this->givenAPage('Section', [self::content('<h2>Section</h2><p>Longue.</p>')]);
        $this->modelAnswers(json_encode(['id' => 'content', 'component' => 'cms:richtext', 'props' => json_encode(['html' => '<h2>Section</h2><p>Courte.</p>'], \JSON_THROW_ON_ERROR)], \JSON_THROW_ON_ERROR));

        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-sections"]//li[@data-section="content"]//form[@data-cms-generate]')->form();
        $form['cms_change_content[text]'] = 'Plus court.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>Courte.</p>', (string) $this->draftHtml($id));
    }

    public function testTheInputOfTheThreadAimedAtASectionWritesThatSectionAloneAgain(): void
    {
        $id = $this->givenAPage('Visée', [self::content('<h2>Visée</h2><p>Longue.</p>'), new Section('other', 'cms:richtext', ['html' => '<p>Autre.</p>'])]);
        $this->modelAnswers(json_encode(['id' => 'content', 'component' => 'cms:richtext', 'props' => json_encode(['html' => '<h2>Visée</h2><p>Courte.</p>'], \JSON_THROW_ON_ERROR)], \JSON_THROW_ON_ERROR));

        $node = $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-change"]//form');
        self::assertSame('disabled', $node->filterXPath('.//input[@name="cms_change[section]"]')->attr('disabled'), 'Until a section is aimed at, the input asks for a change of the whole draft.');
        self::assertStringEndsWith('/revise', (string) parse_url((string) $node->attr('action'), \PHP_URL_PATH));
        $aimed = (string) $node->attr('data-cms-section-action');
        self::assertStringEndsWith('/section', (string) parse_url($aimed, \PHP_URL_PATH), 'The input knows the route of a section.');

        // What the script does once a section is aimed at: the field goes
        // with the form, which posts to the route of a section.
        $form = $node->form();
        $form['cms_change[text]'] = 'Plus court.';
        $parameters = $form->getPhpValues();
        self::assertIsArray($parameters['cms_change']);
        $parameters['cms_change']['section'] = 'content';

        self::assertSame(302, $this->sendRequest('POST', $aimed, $parameters));
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>Courte.</p>', (string) $this->draftHtml($id));
        self::assertStringContainsString('<p>Autre.</p>', (string) $this->draftHtml($id), 'The other section is kept as it was.');
    }

    public function testALanguageWithoutContentIsWrittenFromAnother(): void
    {
        [$source, $target] = $this->twoLocales();
        $id = $this->givenAPage('Traduction', [self::content('<h2>Traduction</h2><p>Le texte source.</p>')]);
        $this->pageWriter()->saveDraft($id, $target, new PageDraft(title: 'Translation'));
        $this->modelAnswers(self::document('<h2>Translation</h2><p>The source text.</p>'));

        $form = $this->openScreen($this->contentUrl($id, $target))->filterXPath('//*[@data-testid="cms-content-translate"]//form');
        self::assertSame(1, $form->count(), 'The screen offers to write this language from the other.');
        $form = $form->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>The source text.</p>', (string) $this->draftHtml($id, $target), 'The language edited holds the new draft.');
        self::assertStringContainsString('<p>Le texte source.</p>', (string) $this->draftHtml($id, $source), 'The source is untouched.');
    }

    public function testALanguageWrittenByHandIsWrittenAgainFromAnotherAndItsDraftIsKept(): void
    {
        [$source, $target] = $this->twoLocales();
        $id = $this->givenAPage('Réécriture', [self::content('<h2>Réécriture</h2><p>Le texte source.</p>')]);
        $this->pageWriter()->saveDraft($id, $target, new PageDraft(title: 'Rewriting'));
        $this->pageWriter()->saveContent($id, $target, new Document([self::content('<h2>Rewriting</h2><p>Written by hand.</p>')]));
        $this->modelAnswers(self::document('<h2>Rewriting</h2><p>The source text.</p>'));

        $screen = $this->openScreen($this->contentUrl($id, $target));
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-content-previous-drafts"]')->count());
        $node = $screen->filterXPath('//*[@data-testid="cms-content-rewrite"]//form');
        self::assertSame(1, $node->count(), 'A language that holds a draft and follows no other can be written again.');
        self::assertNotSame('', (string) $node->attr('data-cms-confirm'), 'Replacing the draft is confirmed first.');
        $form = $node->form();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(1, $this->callsToTheModel());
        self::assertStringContainsString('<p>The source text.</p>', (string) $this->draftHtml($id, $target), 'The language edited holds the new draft.');
        self::assertStringContainsString('<p>Le texte source.</p>', (string) $this->draftHtml($id, $source), 'The source is untouched.');

        $restore = $this->openScreen($this->contentUrl($id, $target))->filterXPath('//*[@data-testid="cms-content-previous-drafts"]//form');
        self::assertSame(1, $restore->count(), 'The draft replaced is kept.');
        $restore = $restore->form();
        self::assertSame(302, $this->sendRequest('POST', $restore->getUri(), $restore->getPhpValues()));
        self::assertStringContainsString('<p>Written by hand.</p>', (string) $this->draftHtml($id, $target), 'And can be put back.');
    }

    public function testALanguageUpToDateWithItsSourceCanStillBeWrittenAgain(): void
    {
        [, $target] = $this->twoLocales();
        $id = $this->givenAPage('À jour', [self::content('<h2>À jour</h2><p>Le texte source.</p>')]);
        $this->pageWriter()->saveDraft($id, $target, new PageDraft(title: 'Up to date'));

        $empty = $this->openScreen($this->contentUrl($id, $target));
        self::assertSame(0, $empty->filterXPath('//*[@data-testid="cms-content-rewrite"]')->count(), 'A language without content has its own form.');
        $this->modelAnswers(self::document('<h2>Up to date</h2><p>First.</p>'), self::document('<h2>Up to date</h2><p>Second.</p>'));
        $form = $empty->filterXPath('//*[@data-testid="cms-content-translate"]//form')->form();
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $screen = $this->openScreen($this->contentUrl($id, $target));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-content-translation-ok"]')->count(), 'Nothing changed in the source.');
        $form = $screen->filterXPath('//*[@data-testid="cms-content-rewrite"]//form')->form();
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('<p>Second.</p>', (string) $this->draftHtml($id, $target));
    }

    public function testALanguageAloneToHoldContentHasNothingToBeWrittenAgainFrom(): void
    {
        $id = $this->givenAPage('Seule', [self::content('<h2>Seule</h2>')]);

        self::assertSame(0, $this->openScreen($this->contentUrl($id))->filterXPath('//*[@data-testid="cms-content-rewrite"]')->count());
    }

    public function testAComponentAskedOnThePageIsDrawnThenKeptAtTheEndOfTheDraft(): void
    {
        $id = $this->givenAPage('Nos formules', [self::content('<h2>Nos formules</h2>')]);
        $this->modelAnswers(ComponentPrompt::json(PriceTable::component()));

        $form = $this->openScreen($this->contentUrl($id))->filterXPath('//form[contains(@action, "/content/component/generate")]');
        self::assertSame(1, $form->count(), 'The screen offers to prototype a component.');
        $form = $form->form();
        $form['request'] = 'Un tableau de prix de deux à quatre formules.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertMatchesRegularExpression(\sprintf('#^(https?://[^/]+)?/admin/cms/pages/%d/content\?edit_locale=%s&component=\d+$#', $id, $this->locale()), $this->lastLocation(), 'Back to the screen in the language edited, on the candidate.');
        self::assertNull($this->siteComponents()->status('PriceTable'), 'Nothing is kept before the editor says so.');

        $keep = $this->openScreen($this->lastLocation())->filterXPath('//*[@data-testid="cms-content-prototype-keep"]');
        self::assertSame(1, $keep->count(), 'The candidate can be kept.');
        $keep = $keep->form();

        self::assertSame(302, $this->sendRequest('POST', $keep->getUri(), $keep->getPhpValues()));
        self::assertSame(SiteComponentRepository::STATUS_DRAFT, $this->siteComponents()->status('PriceTable'), 'Kept as a prototype of the page.');
        self::assertSame(['cms:richtext', 'Site:PriceTable'], $this->draftComponents($id), 'Added at the end of the draft.');
    }

    public function testAComponentOfTheSiteIsAskedThenKept(): void
    {
        $this->modelAnswers(ComponentPrompt::json(PriceTable::component()));

        $form = $this->openScreen('/admin/cms/components/site/new')->filterXPath('//form[contains(@action, "/admin/cms/components/site/generate")]');
        self::assertSame(1, $form->count(), 'The screen offers to ask for a component.');
        $form = $form->form();
        $form['request'] = 'Un tableau de prix.';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertMatchesRegularExpression('#^(https?://[^/]+)?/admin/cms/components/site/candidates/\d+$#', $this->lastLocation());
        self::assertSame(1, $this->callsToTheModel());

        $keep = $this->openScreen($this->lastLocation())->filterXPath('//*[@data-testid="cms-site-component-keep"]')->form();

        self::assertSame(302, $this->sendRequest('POST', $keep->getUri(), $keep->getPhpValues()));
        self::assertStringEndsWith('/admin/cms/components/Site:PriceTable', $this->lastLocation());
        self::assertSame(SiteComponentRepository::STATUS_READY, $this->siteComponents()->status('PriceTable'), 'Kept for the whole site.');
    }

    public function testTheSettingsOfAPageOfferTheBriefBesideTheirTexts(): void
    {
        $id = $this->givenAPage('Atelier', [self::content('<h2>Atelier</h2>')]);
        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d?edit_locale=%s', $id, $this->locale()));

        $config = $screen->filterXPath('//script[@data-cms-text-brief-config]');
        self::assertSame(1, $config->count(), 'The screen carries the configuration of the button.');
        self::assertSame(1, $screen->filterXPath('//script[contains(@src, "rich-text-brief.js")]')->count(), 'And its script.');
        $config = json_decode($config->text(''), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame(['page', $id, $this->locale()], [$config['type'], $config['id'], $config['locale']]);
        self::assertSame('/admin/cms/text/generate', parse_url((string) $config['url'], \PHP_URL_PATH));
    }

    public function testTheSettingsOfAPageOfferNoBriefToAnAdministratorWithoutTheRightToGenerate(): void
    {
        $id = $this->givenAPage('Atelier', [self::content('<h2>Atelier</h2>')]);
        $this->signInWithEveryRightBut(CmsResources::GENERATE);
        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d?edit_locale=%s', $id, $this->locale()));

        self::assertGreaterThan(0, $screen->filterXPath('//form')->count(), 'The settings are drawn.');
        self::assertSame(0, $screen->filterXPath('//script[@data-cms-text-brief-config]')->count(), 'No configuration of the button.');
        self::assertSame(0, $screen->filterXPath('//script[contains(@src, "rich-text-brief.js")]')->count(), 'Nor its script.');
    }

    public function testATextIsWrittenFromABriefAndReadBackByTheIdOfItsCall(): void
    {
        $id = $this->givenAPage('Atelier', [self::content('<h2>Atelier</h2>')]);
        $server = $this->scriptHeaders($this->openScreen($this->contentUrl($id)));
        // A new one each time: the answer outlives the run in the cache of the host.
        $call = 'a1b2c3d4-e5f6-4789-8abc-'.bin2hex(random_bytes(6));
        $this->modelAnswers('{"html":"<p>Un atelier <strong>ouvert</strong> le samedi.</p>"}');

        self::assertSame(404, $this->sendRequest('POST', '/admin/cms/text/outcome', ['request' => $call], $server), 'Nothing is kept before the call.');
        self::assertSame(200, $this->sendRequest('POST', '/admin/cms/text/generate', $this->textParameters(['id' => (string) $id, 'request' => $call]), $server));
        $answer = json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('<p>Un atelier <strong>ouvert</strong> le samedi.</p>', $answer['html']);

        self::assertSame(200, $this->sendRequest('POST', '/admin/cms/text/outcome', ['request' => $call], $server), 'The answer is read back.');
        self::assertSame($answer, json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR));
        self::assertSame(1, $this->callsToTheModel());
    }

    /**
     * A form whose object has no id yet (a page being created) posts the field of the id empty: the text is written
     * all the same, never refused as a bad request.
     */
    public function testATextIsWrittenForAnObjectWithoutAnIdYet(): void
    {
        $server = $this->scriptHeaders($this->openScreen('/admin/cms/pages?edit_locale='.$this->locale()));
        $this->modelAnswers('{"html":"<p>Une page neuve.</p>"}');

        self::assertSame(200, $this->sendRequest('POST', '/admin/cms/text/generate', $this->textParameters(['id' => '']), $server), $this->lastBody());
        self::assertSame('<p>Une page neuve.</p>', json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR)['html']);
    }

    public function testEveryRouteOfTheGeneratorRefusesAnAdministratorWithoutTheRightToGenerate(): void
    {
        $id = $this->givenAPage('Sans droit', [self::content('<h2>Sans droit</h2>')]);
        $this->signInWithoutTheGenerator();
        $screen = $this->openScreen($this->contentUrl($id));
        $token = $this->tokenOfTheForms($screen);

        foreach ($this->writes($id) as $name => [$url, $values]) {
            self::assertSame(403, $this->sendRequest('POST', $url, ['_token' => $token, ...$values]), $name);
        }

        foreach (['/admin/cms/text/generate' => $this->textParameters(), '/admin/cms/text/outcome' => ['request' => 'a1b2c3d4-e5f6-4789-8abc-def012345678']] as $url => $values) {
            self::assertSame(403, $this->sendRequest('POST', $url, $values, $this->scriptHeaders($screen)), $url);
        }

        self::assertSame(0, $this->callsToTheModel(), 'The model is not called.');
    }

    public function testAComponentIsAskedOnlyWithTheGeneratorTheSettingsAndTheCustomCode(): void
    {
        $id = $this->givenAPage('Composant', [self::content('<h2>Composant</h2>')]);
        $components = array_intersect_key($this->writes($id), array_flip(['admin.cms.pages.content.component.generate', 'admin.cms.pages.content.component.keep', 'admin.cms.components.site.generate']));

        foreach ([CmsResources::GENERATE, CmsResources::SETTINGS, CmsResources::CUSTOM_CODE] as $right) {
            $this->signInWithEveryRightBut($right);
            $token = $this->tokenOfTheForms($this->openScreen($this->contentUrl($id)));

            foreach ($components as $name => [$url, $values]) {
                self::assertSame(403, $this->sendRequest('POST', $url, ['_token' => $token, ...$values]), $name.' without '.$right);
            }
        }

        self::assertSame(0, $this->callsToTheModel(), 'The model is not called.');
    }

    public function testEveryRouteOfTheGeneratorRefusesARequestWithoutTheTokenOfTheScreens(): void
    {
        $id = $this->givenAPage('Sans jeton', [self::content('<h2>Sans jeton</h2>')]);
        $this->modelAnswers(self::document('<h2>X</h2>'));
        $sameSite = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];

        foreach ($this->writes($id) as $name => [$url, $values]) {
            self::assertSame(403, $this->sendRequest('POST', $url, $values, $sameSite), $name.' without the token.');
            self::assertSame(403, $this->sendRequest('POST', $url, ['_token' => 'forged', ...$values], $sameSite), $name.' with a forged token.');
        }

        $script = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

        foreach (['/admin/cms/text/generate' => $this->textParameters(), '/admin/cms/text/outcome' => ['request' => 'a1b2c3d4-e5f6-4789-8abc-def012345678']] as $url => $values) {
            self::assertSame(403, $this->sendRequest('POST', $url, $values, $script), $url.' without the token.');
            self::assertSame(403, $this->sendRequest('POST', $url, $values, [...$script, 'HTTP_X_CSRF_TOKEN' => 'forged']), $url.' with a forged token.');
        }

        self::assertSame(0, $this->callsToTheModel(), 'The model is not called.');
        self::assertSame(['content'], array_map(static fn (Section $section): string => $section->id, $this->draft($id)->sections ?? []), 'The draft is as it was.');
    }

    /**
     * The forms of the generator, by route: where they post and what they post, without the token.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    private function writes(int $id): array
    {
        $page = \sprintf('/admin/cms/pages/%d/content', $id);
        $query = '?edit_locale='.$this->locale();

        return [
            'admin.cms.pages.content.generate' => [$page.'/generate'.$query, ['cms_brief' => ['text' => 'Une page.']]],
            'admin.cms.pages.content.revise' => [$page.'/revise'.$query, ['cms_change' => ['text' => 'Plus court.']]],
            'admin.cms.pages.content.section' => [$page.'/section'.$query, ['cms_change_content' => ['text' => 'Plus court.', 'section' => 'content']]],
            'admin.cms.pages.content.translate' => [$page.'/translate'.$query, ['source' => $this->twoLocales()[1]]],
            'admin.cms.pages.content.component.generate' => [$page.'/component/generate'.$query, ['request' => 'Un tableau de prix.']],
            'admin.cms.pages.content.component.keep' => [$page.'/component/keep'.$query, ['candidate' => '1']],
            'admin.cms.components.site.generate' => ['/admin/cms/components/site/generate', ['request' => 'Un tableau de prix.']],
        ];
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function textParameters(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'page',
            'id' => '0',
            'locale' => $this->locale(),
            'field' => 'summary',
            'title' => 'Atelier',
            'brief' => 'Deux phrases sur l’atelier.',
            'request' => 'f0e1d2c3-b4a5-4968-8776-655443322110',
        ];
    }

    /**
     * What the script of the button sends: the request of a script, with the token the layout gives the scripts.
     *
     * @return array<string, string>
     */
    private function scriptHeaders(Crawler $screen): array
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $meta->attr('content')];
    }

    private function tokenOfTheForms(Crawler $screen): string
    {
        $token = $screen->filterXPath('//form[starts-with(@action, "/admin/cms/pages/")]//input[@name="_token"]');
        self::assertGreaterThan(0, $token->count(), 'The screen carries forms with a token.');

        return (string) $token->attr('value');
    }

    /**
     * @param list<Section> $sections
     */
    private function givenAPage(string $title, array $sections): int
    {
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title));

        if ([] !== $sections) {
            $this->pageWriter()->saveContent($id, $this->locale(), new Document($sections));
        }

        return $id;
    }

    private static function content(string $html): Section
    {
        return new Section('content', 'cms:richtext', ['html' => $html]);
    }

    /** A document as the model writes it, the props of a section a JSON object written as a string. */
    private static function document(string $html): string
    {
        return json_encode([
            'version' => 1,
            'sections' => [['id' => 'content', 'component' => 'cms:richtext', 'props' => json_encode(['html' => $html], \JSON_THROW_ON_ERROR)]],
        ], \JSON_THROW_ON_ERROR);
    }

    private function contentUrl(int $id, ?string $locale = null): string
    {
        return \sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $locale ?? $this->locale());
    }

    private function draft(int $id, ?string $locale = null): ?Document
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $this->adminPages()->draftDocument($page, $locale ?? $this->locale());
    }

    private function draftHtml(int $id, ?string $locale = null): ?string
    {
        $page = $this->adminPages()->findLive($id);
        self::assertNotNull($page);

        return $this->adminPages()->draftHtml($page, $locale ?? $this->locale());
    }

    /** @return list<string> */
    private function draftComponents(int $id): array
    {
        return array_map(static fn (Section $section): string => $section->component, $this->draft($id)->sections ?? []);
    }
}
