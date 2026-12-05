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

use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The screens of the forms, requested over HTTP through the whole kernel by an administrator: the list, the creation, the
 * settings in two languages, the fields added, moved and deleted, the privacy policy page, the deletion. Same pattern as
 * `TagScreenContract`: `data-testid` and what the ports hold, selected by XPath.
 */
trait FormScreenContract
{
    private const string FORMS = '/admin/cms/forms';

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    /** The access of the administrator signed in is cut down to one level of one right. */
    abstract protected function signInWithAccess(string $resource, AccessLevel $access): void;

    abstract protected function formRows(): FormRows;

    abstract protected function pageRows(): PageRows;

    /** Starts to record what the activity log is given. */
    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> what the activity log was given since */
    abstract protected function activityLogged(): array;

    /** The `Location` header of the last answer. */
    abstract protected function lastLocation(): string;

    /** @return array{string, string} two locales the site offers, the one the screen opens in first */
    abstract protected function twoLocales(): array;

    public function testTheListShowsTheFormsInTheLanguageOfTheScreen(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->givenForm('screen-contact', [$first => 'Contactez-nous', $second => 'Contact us']);

        $inFirst = $this->openScreen(self::FORMS.'?edit_locale='.$first)->filterXPath(\sprintf('//*[@data-testid="cms-form-row-%d"]', $id));
        self::assertStringContainsString('Contactez-nous', $inFirst->text(''));
        self::assertStringContainsString('screen-contact', $inFirst->text(''));
        self::assertStringContainsString('edit_locale='.$first, (string) $inFirst->filterXPath('.//a')->attr('href'), 'The links keep the language being edited.');
        self::assertStringNotContainsString('edit_language_id', (string) $inFirst->filterXPath('.//a')->attr('href'));

        $inSecond = $this->openScreen(self::FORMS.'?edit_locale='.$second)->filterXPath(\sprintf('//*[@data-testid="cms-form-row-%d"]', $id));
        self::assertStringContainsString('Contact us', $inSecond->text(''));
    }

    public function testAFormIsCreatedInTheLanguageBeingEdited(): void
    {
        [$first, $second] = $this->twoLocales();
        $form = $this->openScreen(self::FORMS.'/new?edit_locale='.$second)->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[title]'] = 'Contact us';
        $form['cms_form[code]'] = 'screen-contact';
        self::assertStringContainsString('edit_locale='.$second, $form->getUri(), 'The form posts in the language being edited.');

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $stored = $this->formRows()->formByCode('screen-contact');
        self::assertNotNull($stored);
        self::assertSame('Contact us', $stored->textIn($second)->title);
        self::assertNull($stored->textIn($first)->title);
        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation());
        self::assertStringContainsString('Contact us', $this->followTheRedirect()->filterXPath('//body')->text(''));
    }

    public function testABlankTitleIsRefusedByTheConstraintsOfTheForm(): void
    {
        $form = $this->openScreen(self::FORMS.'/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[title]'] = '   ';
        $form['cms_form[code]'] = 'screen-blank';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count(), 'The refusal is shown on the field.');
        self::assertNull($this->formRows()->formByCode('screen-blank'));
    }

    public function testACodeThatIsNotLowercaseOrAlreadyTakenIsRefused(): void
    {
        $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $before = \count($this->formRows()->forms());

        foreach (['Bad Code', 'screen-contact'] as $code) {
            $form = $this->openScreen(self::FORMS.'/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
            $form['cms_form[title]'] = 'Another';
            $form['cms_form[code]'] = $code;

            self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), $code);
            self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count(), $code);
        }

        self::assertCount($before, $this->formRows()->forms());
    }

    public function testABlankCodeAndARecipientThatIsNotAnAddressAreRefused(): void
    {
        foreach ([['code' => '', 'recipients' => ''], ['code' => 'screen-recipients', 'recipients' => 'not-an-address']] as $values) {
            $form = $this->openScreen(self::FORMS.'/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
            $form['cms_form[title]'] = 'Refused';
            $form['cms_form[code]'] = $values['code'];
            $form['cms_form[recipients]'] = $values['recipients'];

            self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), json_encode($values) ?: '');
            self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count(), json_encode($values) ?: '');
        }

        self::assertNull($this->formRows()->formByCode('screen-recipients'));
        self::assertNull($this->formRows()->formByCode(''));
    }

    public function testTheSettingsAreEditedInTwoLanguagesEachKeepingItsOwnTexts(): void
    {
        [$first, $second] = $this->twoLocales();
        $id = $this->givenForm('screen-contact', [$first => 'Contactez-nous']);

        $form = $this->openScreen(\sprintf('%s/%d?edit_locale=%s', self::FORMS, $id, $second))->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        self::assertSame('', $form['cms_form[title]']->getValue(), 'The other language has no text yet.');
        $form['cms_form[title]'] = 'Contact us';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $stored = $this->formRows()->form($id);
        self::assertNotNull($stored);
        self::assertSame('Contact us', $stored->textIn($second)->title);
        self::assertSame('Contactez-nous', $stored->textIn($first)->title);
        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation());
    }

    public function testAFieldIsAddedInTheLanguageBeingEdited(): void
    {
        [, $second] = $this->twoLocales();
        $id = $this->givenForm('screen-contact', [$second => 'Contact us']);
        $form = $this->openScreen(\sprintf('%s/%d?edit_locale=%s', self::FORMS, $id, $second))->filterXPath('//*[@data-testid="cms-form-field-submit"]')->form();
        $form['cms_form_field[type]'] = 'text';
        $form['cms_form_field[name]'] = 'name';
        $form['cms_form_field[label]'] = 'Your name';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $fields = $this->formRows()->fields($id);
        self::assertCount(1, $fields);
        self::assertSame('name', $fields[0]->name);
        self::assertSame('Your name', $fields[0]->textIn($second)->label);
        self::assertSame(1, $this->followTheRedirect()->filterXPath(\sprintf('//*[@data-testid="cms-form-field-%d"]', $fields[0]->id))->count());
    }

    public function testAFieldNameAlreadyUsedIsRefused(): void
    {
        $id = $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $this->givenField($id, 'name', [$this->twoLocales()[0] => 'Name']);
        $form = $this->openScreen(self::FORMS.'/'.$id)->filterXPath('//*[@data-testid="cms-form-field-submit"]')->form();
        $form['cms_form_field[type]'] = 'text';
        $form['cms_form_field[name]'] = 'name';
        $form['cms_form_field[label]'] = 'Again';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count());
        self::assertCount(1, $this->formRows()->fields($id));
    }

    public function testAFieldIsMovedUpThenDeleted(): void
    {
        $id = $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $first = $this->givenField($id, 'first', [$this->twoLocales()[0] => 'First']);
        $second = $this->givenField($id, 'second', [$this->twoLocales()[0] => 'Second']);
        self::assertSame(['first', 'second'], $this->fieldNames($id));
        $moveForm = $this->openScreen(\sprintf('%s/%d?edit_locale=%s', self::FORMS, $id, $this->twoLocales()[1]))->filterXPath(\sprintf('//form[contains(@action, "/fields/%d/move/up")]', $second));
        self::assertStringContainsString('edit_locale='.$this->twoLocales()[1], (string) $moveForm->attr('action'), 'The arrows move the field in the language being edited.');

        self::assertSame(302, $this->postTheFormOf(\sprintf('%s/%d?edit_locale=%s', self::FORMS, $id, $this->twoLocales()[1]), \sprintf('/fields/%d/move/up', $second)));
        self::assertStringContainsString('edit_locale='.$this->twoLocales()[1], $this->lastLocation(), 'The redirect keeps the language being edited.');
        self::assertSame(['second', 'first'], $this->fieldNames($id));

        self::assertSame(302, $this->postTheFormOf(\sprintf('%s/%d', self::FORMS, $id), \sprintf('/fields/%d/move/down', $second)));
        self::assertSame(['first', 'second'], $this->fieldNames($id));

        self::assertSame(302, $this->postTheFormOf(\sprintf('%s/%d', self::FORMS, $id), \sprintf('/fields/%d/delete', $first)));
        self::assertSame(['second'], $this->fieldNames($id));
        self::assertSame(0, $this->followTheRedirect()->filterXPath(\sprintf('//*[@data-testid="cms-form-field-%d"]', $first))->count());
    }

    public function testEachGestureIsLoggedUnderItsActionAndItsRight(): void
    {
        $this->beginActivityLog();
        $form = $this->openScreen(self::FORMS.'/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[title]'] = 'Logged';
        $form['cms_form[code]'] = 'screen-logged';
        $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
        $id = $this->formRows()->formByCode('screen-logged')?->id;
        self::assertNotNull($id);

        $field = $this->openScreen(self::FORMS.'/'.$id)->filterXPath('//*[@data-testid="cms-form-field-submit"]')->form();
        $field['cms_form_field[type]'] = 'text';
        $field['cms_form_field[name]'] = 'name';
        $field['cms_form_field[label]'] = 'Name';
        $this->sendRequest('POST', $field->getUri(), $field->getPhpValues());

        $delete = $this->openScreen(self::FORMS.'/'.$id)->filterXPath('//button[contains(@formaction, "/delete")]')->form();
        $this->sendRequest('POST', $delete->getUri(), $delete->getPhpValues());

        self::assertSame(
            [['CREATE', 'CMS form "screen-logged" saved'], ['CREATE', 'CMS form "screen-logged": field "name" saved'], ['DELETE', 'CMS form "screen-logged" deleted']],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['message']], $this->activityLogged()),
        );
        self::assertSame(['admin.cms.form'], array_values(array_unique(array_column($this->activityLogged(), 'resource'))));
    }

    public function testARetentionBelowZeroIsRefused(): void
    {
        $form = $this->openScreen(self::FORMS.'/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[title]'] = 'Retention';
        $form['cms_form[code]'] = 'screen-retention';
        $form['cms_form[retentionDays]'] = '-1';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertNull($this->formRows()->formByCode('screen-retention'));
    }

    public function testThePrivacyPolicyPageHasToExistOutOfTheBin(): void
    {
        $id = $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $parent = $this->pageRows()->create(new NewPage());
        $child = $this->pageRows()->create(new NewPage(parent: $parent));
        $binned = $this->pageRows()->create(new NewPage());
        $this->pageRows()->moveToBin([$binned], null);

        self::assertSame(200, $this->savePrivacyPage($id, 999999999));
        self::assertNull($this->formRows()->form($id)?->privacyPolicyPageId, 'A page that does not exist is refused.');

        self::assertSame(200, $this->savePrivacyPage($id, $binned));
        self::assertNull($this->formRows()->form($id)?->privacyPolicyPageId, 'A page in the bin is refused.');

        self::assertSame(302, $this->savePrivacyPage($id, $child));
        self::assertSame($child, $this->formRows()->form($id)?->privacyPolicyPageId, 'A page under another is a page like any other.');
    }

    public function testAFormIsDeletedWithItsRowGoneFromTheList(): void
    {
        $id = $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $other = $this->givenForm('screen-other', [$this->twoLocales()[0] => 'Other']);

        // The button of the settings form posts it to the deletion.
        $form = $this->openScreen(self::FORMS.'/'.$id)->filterXPath('//button[contains(@formaction, "/delete")]')->form();
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString('edit_locale=', $this->lastLocation(), 'The redirect keeps the language being edited.');
        self::assertNull($this->formRows()->liveForm($id));
        self::assertNotNull($this->formRows()->liveForm($other));
        $list = $this->followTheRedirect();
        self::assertSame(0, $list->filterXPath(\sprintf('//*[@data-testid="cms-form-row-%d"]', $id))->count());
        self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-form-row-%d"]', $other))->count());
    }

    public function testSeeingTheFormsIsNotTheRightToChangeThem(): void
    {
        $id = $this->givenForm('screen-contact', [$this->twoLocales()[0] => 'Contact']);
        $this->signInWithAccess('admin.cms.form', AccessLevel::View);

        $list = $this->openScreen(self::FORMS);
        self::assertSame(0, $list->filterXPath('//a[contains(@href, "/forms/new")]')->count(), 'No link to create for who may not.');
        $edit = $this->openScreen(self::FORMS.'/'.$id);
        self::assertSame(0, $edit->filterXPath('//button[contains(@formaction, "/delete")]')->count(), 'No button to delete for who may not.');
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => (string) $edit->filterXPath('//meta[@name="bo-token"]')->attr('content')];

        self::assertSame(403, $this->sendRequest('POST', self::FORMS.'/new', ['cms_form' => ['title' => 'New', 'code' => 'new-one']], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', self::FORMS, $id), [], $server));
        $first = $this->givenField($id, 'first', [$this->twoLocales()[0] => 'First']);
        $second = $this->givenField($id, 'second', [$this->twoLocales()[0] => 'Second']);
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/fields/%d/move/up', self::FORMS, $id, $second), [], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/fields/%d/delete', self::FORMS, $id, $first), [], $server));
        self::assertSame(['first', 'second'], $this->fieldNames($id));
        self::assertNull($this->formRows()->formByCode('new-one'));
        self::assertNotNull($this->formRows()->liveForm($id));
    }

    public function testWhoMayOnlyLookAtTheFormsSeesNoButtonToWrite(): void
    {
        $id = $this->givenForm('seen-only', [$this->twoLocales()[0] => 'Seen only']);
        $first = $this->givenField($id, 'first', [$this->twoLocales()[0] => 'First']);
        $write = [
            'the list has a link for a new form' => ['list', '//a[contains(@href, "/forms/new")]'],
            'a field has arrows to move' => ['edit', '//form[contains(@action, "/fields/'.$first.'/move/")]'],
            'a field has a link to edit' => ['edit', '//a[contains(@href, "/fields/'.$first.'")]'],
            'a field has a button to delete' => ['edit', '//form[contains(@action, "/fields/'.$first.'/delete")]'],
            'the screen has a form to add a field' => ['edit', '//*[@data-testid="cms-form-field-submit"]'],
            'the settings save' => ['edit', '//*[@data-testid="cms-form-settings-submit"]'],
            'the settings delete the form' => ['edit', '//button[contains(@formaction, "/delete")]'],
        ];
        $screens = fn (): array => [
            'list' => $this->openScreen(self::FORMS),
            'edit' => $this->openScreen(self::FORMS.'/'.$id),
        ];
        $asEditor = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertGreaterThan(0, $asEditor[$name]->filterXPath($xpath)->count(), 'An editor sees it: '.$what.'.');
        }

        $this->signInWithAccess('admin.cms.form', AccessLevel::View);
        $asViewer = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertSame(0, $asViewer[$name]->filterXPath($xpath)->count(), 'No such thing for a viewer: '.$what.'.');
        }

        self::assertSame(0, $asViewer['edit']->filterXPath('//form[@method="post"]//button[@type="submit"]')->count());
    }

    public function testAFormThatDoesNotExistAnswers404(): void
    {
        self::assertSame(404, $this->sendRequest('GET', self::FORMS.'/999999999'));
        self::assertSame(404, $this->sendRequest('GET', self::FORMS.'/999999999/submissions'));
    }

    /**
     * @param array<string, string> $titles by locale
     */
    private function givenForm(string $code, array $titles): int
    {
        return $this->formRows()->addForm(
            new FormValues(code: $code, retentionDays: 30),
            array_map(static fn (string $title): FormTexts => new FormTexts(title: $title), $titles),
        );
    }

    /**
     * @param array<string, string> $labels by locale
     */
    private function givenField(int $formId, string $name, array $labels): int
    {
        return $this->formRows()->addField(
            $formId,
            $this->formRows()->nextFieldPosition($formId),
            new FieldValues('text', $name),
            array_map(static fn (string $label): FieldTexts => new FieldTexts(label: $label), $labels),
        );
    }

    /** @return list<string> */
    private function fieldNames(int $formId): array
    {
        return array_map(static fn (StoredFormField $field): string => $field->name, $this->formRows()->fields($formId));
    }

    private function savePrivacyPage(int $formId, int $pageId): int
    {
        $form = $this->openScreen(self::FORMS.'/'.$formId)->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[privacyPolicyPageId]'] = (string) $pageId;

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    /** Posts the form of the screen whose action ends with the given path, with the token it carries. */
    private function postTheFormOf(string $screen, string $actionEnd): int
    {
        $forms = $this->openScreen($screen)->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => str_ends_with((string) parse_url((string) $form->attr('action'), \PHP_URL_PATH), $actionEnd),
        );
        self::assertGreaterThan(0, $forms->count(), 'No form of the screen posts to '.$actionEnd);

        return $this->sendRequest('POST', (string) $forms->first()->attr('action'), ['_token' => (string) $forms->first()->filterXPath('descendant-or-self::input[@name="_token"]')->attr('value')]);
    }

    private function errorXPath(): string
    {
        return '//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ") or contains(concat(" ", normalize-space(@class), " "), " form-error-message ")]';
    }
}
