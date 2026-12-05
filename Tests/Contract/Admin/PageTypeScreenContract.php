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

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Page\PageTypeCode;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page types screen, requested over HTTP through the whole kernel by an administrator: the list, adding a type,
 * deleting one, describing it in a language, its fields and their order, its model, the unknown types, the right to see
 * that is not the right to change. Where the content editor is, and what the host serves around the screen, stays in the
 * test of its host.
 */
trait PageTypeScreenContract
{
    private const string TYPES = '/admin/cms/settings/page-types';

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    /** The access of the administrator signed in is cut down to the view of the settings. */
    abstract protected function signInAsViewerOfTheSettings(): void;

    abstract protected function pageRows(): PageRows;

    abstract protected function typeRepository(): PageTypeRepository;

    abstract protected function typeWriter(): PageTypeWriter;

    /**
     * The language the screens open in, then another one the site offers.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function twoLocales(): array;

    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> */
    abstract protected function activityLogged(): array;

    public function testTheListShowsEachTypeWithWhatItHoldsInTheEditedLanguage(): void
    {
        [$first, $second] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $this->typeWriter()->describe('recipe', $second, 'Recipe', null, null);
        $this->typeWriter()->describe('recipe', $first, 'Recette', null, new Brief('Une recette de saison.'));
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'difficulty', 'kind' => 'text', 'label' => 'Difficulté']);
        $this->typeWriter()->add('plain');
        $this->pageRows()->create(new NewPage(pageType: 'recipe'));
        self::assertSame(1, $this->typeRepository()->countPagesOfType('recipe'));

        $screen = $this->openScreen(self::TYPES);

        self::assertSame('Recette', trim($screen->filterXPath('//*[@data-testid="cms-page-type-edit-recipe"]')->text('')));
        $held = $screen->filterXPath('//*[@data-testid="cms-page-type-template-of-recipe"]')->text('');
        self::assertStringContainsString('2 field(s)', $held);
        self::assertStringContainsString('Brief', $held);
        self::assertStringNotContainsString('Model page', $held);
        self::assertSame('1', trim($screen->filterXPath('//*[@data-testid="cms-page-type-pages-recipe"]')->text('')));
        self::assertNotSame('', (string) $screen->filterXPath('//*[@data-testid="cms-page-type-template-recipe"]')->attr('data-source'), 'The template the type is displayed with.');
        self::assertSame('—', trim($screen->filterXPath('//*[@data-testid="cms-page-type-template-of-plain"]')->text('')), 'A type with nothing in it says so.');
        self::assertSame('0', trim($screen->filterXPath('//*[@data-testid="cms-page-type-pages-plain"]')->text('')));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-page-type-row-default"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-page-type-delete-default"]')->count(), 'The default type offers no deletion.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-page-type-delete-recipe"]')->count());
        self::assertStringContainsString('confirm(', (string) $screen->filterXPath('//form[contains(@action, "/recipe/delete")]')->attr('onsubmit'), 'The deletion asks first.');

        $other = $this->openScreen(self::TYPES.'?edit_locale='.$second);
        self::assertSame('Recipe', trim($other->filterXPath('//*[@data-testid="cms-page-type-edit-recipe"]')->text('')), 'The title is read in the language being edited.');
    }

    public function testAValidCodeIsAddedAndSaidSo(): void
    {
        self::assertSame(302, $this->submitCode('recipe'));

        self::assertTrue($this->typeRepository()->exists('recipe'));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'The flash tells it.');
        self::assertSame(1, $this->lastScreen()->filterXPath('//*[@data-testid="cms-page-type-row-recipe"]')->count());
    }

    public function testACodeThatIsNotOneIsRefusedOnTheField(): void
    {
        $before = \count($this->typeRepository()->codes());

        foreach (['Recette du jour', 'recette--du-jour', 'a'.str_repeat('b', PageTypeCode::MAX_LENGTH), ''] as $refused) {
            self::assertSame(200, $this->submitCode($refused), '"'.$refused.'"');
            self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count(), 'The refusal is shown on the field: "'.$refused.'"');
        }

        self::assertFalse($this->typeRepository()->exists('Recette du jour'));
        self::assertCount($before, $this->typeRepository()->codes(), 'No type was added.');
    }

    public function testATypeTheSiteHasIsNotAddedTwice(): void
    {
        $this->typeWriter()->add('recipe');
        $before = \count($this->typeRepository()->codes());

        self::assertSame(200, $this->submitCode('recipe'));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count());
        self::assertCount($before, $this->typeRepository()->codes());
    }

    public function testATypeNoPageHasIsDeletedWithItsModel(): void
    {
        $this->typeWriter()->add('recipe');
        self::assertSame(302, $this->createModelOf('recipe'));
        $model = $this->typeRepository()->modelOf('recipe');
        self::assertNotNull($model);

        self::assertSame(302, $this->deleteType('recipe'));

        self::assertFalse($this->typeRepository()->exists('recipe'));
        self::assertNull($this->pageRows()->find($model->id), 'The model goes with its type.');
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count());
    }

    public function testATypeAPageHasIsKeptAndTheCountIsSaid(): void
    {
        $this->typeWriter()->add('recipe');
        $this->pageRows()->create(new NewPage(pageType: 'recipe'));

        self::assertSame(302, $this->deleteType('recipe'));

        self::assertTrue($this->typeRepository()->exists('recipe'));
        $alert = $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->text('');
        self::assertStringContainsString('"recipe"', $alert);
        self::assertStringContainsString('1 page(s)', $alert);
    }

    public function testATypeOnlyABinnedPageHasIsKept(): void
    {
        $this->typeWriter()->add('recipe');
        $page = $this->pageRows()->create(new NewPage(pageType: 'recipe'));
        $this->pageRows()->moveToBin([$page], null);

        self::assertSame(302, $this->deleteType('recipe'));

        self::assertTrue($this->typeRepository()->exists('recipe'), 'The bin counts.');
        self::assertStringContainsString('1 page(s)', $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->text(''));
    }

    public function testTheDefaultTypeAndAnUnknownOneCannotBeDeleted(): void
    {
        $this->typeWriter()->add('recipe');
        $token = $this->typeTokenOfTheForm($this->openScreen(self::TYPES), self::TYPES.'/recipe/delete');

        foreach (['default', 'DEFAULT', 'Default', 'default%20', 'nothing-like-it'] as $spelling) {
            self::assertSame(404, $this->sendRequest('POST', self::TYPES.'/'.$spelling.'/delete', ['_token' => $token]), $spelling);
        }

        self::assertTrue($this->typeRepository()->exists('default'));
    }

    public function testATypeIsDescribedInTheEditedLanguageAndTheOtherLanguageIsKept(): void
    {
        [$first, $second] = $this->twoLocales();
        $this->typeWriter()->add('recipe');

        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-save"]')->form();
        $form['page_type_edit[title]'] = 'Recette';
        $form['page_type_edit[description]'] = 'Une recette, pas à pas.';
        $form['page_type_edit[briefText]'] = 'Une recette de saison.';
        $form['page_type_edit[briefTone]'] = 'chaleureux';
        $form['page_type_edit[briefAudience]'] = 'cuisiniers';
        $form['page_type_edit[instructions]'] = "- 300 mots au plus.\n- Les ingrédients d'abord.";
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $details = $this->typeRepository()->details('recipe');
        self::assertSame('Recette', $details->title($first));
        self::assertSame('Une recette, pas à pas.', $details->descriptions[$first] ?? null);
        self::assertSame('Une recette de saison.', $details->brief()?->text);
        self::assertSame('chaleureux', $details->brief()->tone);
        self::assertSame('cuisiniers', $details->brief()->audience);
        self::assertSame("- 300 mots au plus.\n- Les ingrédients d'abord.", $details->instructions());
        $shown = $this->followTheRedirect();
        self::assertStringContainsString('300 mots au plus.', $shown->filterXPath('//*[@data-testid="cms-page-type-instructions"]')->text(''), 'The screen shows what was saved.');
        self::assertGreaterThan(0, $shown->filterXPath('//*[@role="alert"]')->count());
        self::assertSame('Recette', $shown->filterXPath('//input[@name="page_type_edit[title]"]')->attr('value'), 'The form opens with the title of the language being edited.');
        self::assertSame('Une recette, pas à pas.', trim($shown->filterXPath('//*[@name="page_type_edit[description]"]')->text('')));

        $form = $this->openScreen(self::TYPES.'/recipe?edit_locale='.$second)->filterXPath('//*[@data-testid="cms-page-type-save"]')->form();
        self::assertSame('', $form['page_type_edit[title]']->getValue(), 'The title of the other language is not the first one.');
        self::assertSame('', $form['page_type_edit[description]']->getValue(), 'Nor is the description.');
        $form['page_type_edit[title]'] = 'Recipe';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('edit_locale='.$second, $this->lastLocation(), 'The save comes back to the language being edited.');

        $details = $this->typeRepository()->details('recipe');
        self::assertSame('Recipe', $details->title($second));
        self::assertSame('Recette', $details->title($first), 'The first language keeps its title.');
        self::assertSame('Une recette de saison.', $details->brief()?->text);
    }

    public function testEachKindOfFieldIsAddedWithItsSettings(): void
    {
        $this->typeWriter()->add('recipe');
        [$first] = $this->twoLocales();
        $settings = [
            'text' => ['max' => '50', 'translated' => '1'],
            'longtext' => ['translated' => '1'],
            'integer' => ['min' => '1', 'max' => '12', 'unit' => 'people', 'required' => '1'],
            'decimal' => ['min' => '0', 'max' => '9'],
            'duration' => [],
            'boolean' => [],
            'choice' => ['choices' => "easy\nhard"],
            'date' => ['required' => '1'],
        ];

        foreach ($settings as $kind => $more) {
            $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
            $values = $form->getPhpValues();
            $values['page_type_field'] = [...$values['page_type_field'], 'kind' => $kind, 'label' => 'Label '.$kind, 'code' => 'f_'.$kind, ...$more];

            self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $values), $kind);
        }

        $fields = $this->typeRepository()->details('recipe')->fields();
        self::assertSame(array_keys($settings), array_map(static fn ($field): string => $field->kind->value, $fields->fields), 'In the order they were added.');
        self::assertSame(50, $fields->find('f_text')?->max);
        self::assertTrue($fields->find('f_text')->translated);
        self::assertSame(1, $fields->find('f_integer')?->min);
        self::assertSame(12, $fields->find('f_integer')->max);
        self::assertSame('people', $fields->find('f_integer')->unit);
        self::assertTrue($fields->find('f_integer')->required);
        self::assertFalse($fields->find('f_decimal')?->required);
        self::assertSame(['easy', 'hard'], $fields->find('f_choice')?->choices);
        self::assertSame('Label date', $fields->find('f_date')?->label($first));
        self::assertSame(8, $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[starts-with(@data-testid, "cms-page-type-field-f_")]')->count(), 'The screen lists them.');
    }

    public function testAFieldIsEditedItsCodeStaysAndTheOtherLanguageIsKept(): void
    {
        [$first, $second] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);

        $screen = $this->openScreen(self::TYPES.'/recipe/fields/servings?edit_locale='.$second);
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-page-type-field-servings"]')->count());
        self::assertNotNull($screen->filterXPath('//input[@name="page_type_field[code]"]')->attr('disabled'), 'The code of a field never changes.');
        self::assertSame('', (string) $screen->filterXPath('//input[@name="page_type_field[label]"]')->attr('value'), 'The label of the other language is empty.');
        self::assertStringContainsString('No label in this language', $screen->filterXPath('//*[@data-testid="cms-page-type-field-servings"]')->text(''), 'The screen says the label is missing in this language.');
        $inFirst = $this->openScreen(self::TYPES.'/recipe/fields/servings?edit_locale='.$first);
        self::assertSame('Personnes', $inFirst->filterXPath('//input[@name="page_type_field[label]"]')->attr('value'), 'The label of the language being edited.');
        self::assertStringNotContainsString('No label in this language', $inFirst->filterXPath('//*[@data-testid="cms-page-type-field-servings"]')->text(''));
        $form = $screen->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
        $form['page_type_field[label]'] = 'People';
        $form['page_type_field[max]'] = '20';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $field = $this->typeRepository()->details('recipe')->fields()->find('servings');
        self::assertSame('People', $field?->label($second));
        self::assertSame('Personnes', $field->label($first), 'The label of the first language is kept.');
        self::assertSame(20, $field->max);
        self::assertCount(1, $this->typeRepository()->details('recipe')->fields()->fields);
    }

    public function testAFieldThatDoesNotHoldTogetherOrRepeatsACodeIsRefusedWithItsMessage(): void
    {
        [$first] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
        $form['page_type_field[kind]'] = 'choice';
        $form['page_type_field[label]'] = 'Difficulté';
        $form['page_type_field[code]'] = 'difficulty';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertStringContainsString('lists the words it takes', $this->lastScreen()->filterXPath('//main')->text(''));
        self::assertTrue($this->typeRepository()->details('recipe')->fields()->isEmpty());

        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
        $form['page_type_field[kind]'] = 'text';
        $form['page_type_field[label]'] = 'Again';
        $form['page_type_field[code]'] = 'servings';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('has a field "servings" already', $this->lastScreen()->filterXPath('//main')->text(''));
        self::assertCount(1, $this->typeRepository()->details('recipe')->fields()->fields);

        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
        $form['page_type_field[label]'] = 'Bad code';
        $form['page_type_field[code]'] = 'Bad Code';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertGreaterThan(0, $this->lastScreen()->filterXPath($this->errorXPath())->count());
        self::assertCount(1, $this->typeRepository()->details('recipe')->fields()->fields);
    }

    public function testTheFieldsMoveUpAndDownAndAreDeleted(): void
    {
        [$first] = $this->twoLocales();
        $this->typeWriter()->add('recipe');

        foreach (['a', 'b', 'c'] as $code) {
            $this->typeWriter()->saveField('recipe', null, $first, ['code' => $code, 'kind' => 'text', 'label' => strtoupper($code)]);
        }

        $screen = $this->openScreen(self::TYPES.'/recipe');
        self::assertSame(1, $screen->filterXPath('//form[contains(@action, "/fields/a/move/up")]//button[@disabled]')->count(), 'The first field cannot go up.');
        self::assertSame(1, $screen->filterXPath('//form[contains(@action, "/fields/c/move/down")]//button[@disabled]')->count(), 'The last field cannot go down.');
        self::assertSame(0, $screen->filterXPath('//form[contains(@action, "/fields/b/move/up")]//button[@disabled]')->count());

        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/b/move/up'));
        self::assertSame(['b', 'a', 'c'], $this->fieldCodes());

        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/b/move/down'));
        self::assertSame(['a', 'b', 'c'], $this->fieldCodes());

        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/b/move/down'));
        self::assertSame(['a', 'c', 'b'], $this->fieldCodes());

        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/a/delete'));
        self::assertSame(['c', 'b'], $this->fieldCodes());
        self::assertStringContainsString(self::TYPES.'/recipe', $this->lastLocation());

        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/c/delete'));
        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/b/delete'));
        self::assertSame([], $this->fieldCodes(), 'The last field can go too.');
        self::assertSame(1, $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-no-field"]')->count());
    }

    public function testAnUnknownFieldAnswers404(): void
    {
        $this->typeWriter()->add('recipe');
        $token = $this->typeTokenOfTheForm($this->openScreen(self::TYPES), self::TYPES.'/recipe/delete');

        self::assertSame(404, $this->sendRequest('GET', self::TYPES.'/recipe/fields/nothing'));
        self::assertSame(404, $this->sendRequest('POST', self::TYPES.'/recipe/fields/nothing/delete', ['_token' => $token]));
    }

    public function testTheModelIsMadeOnceNamedAfterItsTypeAndOpensOnOnePageOfTheAdministration(): void
    {
        [$first] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        self::assertNull($this->typeRepository()->modelOf('recipe'));
        $screen = $this->openScreen(self::TYPES.'/recipe');
        self::assertSame(1, $screen->filterXPath('//form[contains(@action, "/recipe/model")]')->count(), 'The screen offers to create it.');

        $token = (string) $screen->filterXPath('//form[contains(@action, "/recipe/model")]//input[@name="_token"]')->attr('value');
        $action = (string) $screen->filterXPath('//form[contains(@action, "/recipe/model")]')->attr('action');

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $token]));

        $model = $this->typeRepository()->modelOf('recipe');
        self::assertNotNull($model);
        self::assertStringContainsString('recipe', (string) $this->pageRows()->textsIn($model->id, $first)->title, 'The title of the model names its type.');
        self::assertMatchesRegularExpression('#/admin/cms/pages/'.$model->id.'(/content)?\?#', $this->lastLocation());
        self::assertStringContainsString('edit_locale='.$first, $this->lastLocation());

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $token]), 'A second click opens the model it made.');
        self::assertSame($model->id, $this->typeRepository()->modelOf('recipe')?->id);
        self::assertSame([$model->id], $this->pageRows()->modelsOf('recipe'));
        self::assertMatchesRegularExpression('#/admin/cms/pages/'.$model->id.'(/content)?\?#', $this->lastLocation());

        $shown = $this->openScreen(self::TYPES.'/recipe');
        self::assertSame(0, $shown->filterXPath('//form[contains(@action, "/recipe/model")]')->count(), 'Once made, the screen no longer offers it.');
        self::assertSame(1, $this->openScreen(self::TYPES)->filterXPath('//*[@data-testid="cms-page-type-template-of-recipe"]//div[contains(., "Model page")]')->count());
    }

    public function testAnUnknownTypeAnswers404EverywhereOnTheScreen(): void
    {
        $this->typeWriter()->add('recipe');
        $token = $this->typeTokenOfTheForm($this->openScreen(self::TYPES), self::TYPES.'/recipe/delete');

        self::assertSame(404, $this->sendRequest('GET', self::TYPES.'/nothing-like-it'));
        self::assertSame(404, $this->sendRequest('GET', self::TYPES.'/nothing-like-it/fields/new'));
        self::assertSame(404, $this->sendRequest('POST', self::TYPES.'/nothing-like-it/model', ['_token' => $token]));
        self::assertSame(404, $this->sendRequest('POST', self::TYPES.'/nothing-like-it/delete', ['_token' => $token]));
        self::assertNull($this->typeRepository()->modelOf('recipe'));
    }

    public function testSeeingTheTypesIsNotTheRightToChangeThem(): void
    {
        [$first] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $this->signInAsViewerOfTheSettings();

        $list = $this->openScreen(self::TYPES);
        self::assertSame(1, $list->filterXPath('//*[@data-testid="cms-page-type-row-recipe"]')->count(), 'The types are readable.');
        self::assertSame(0, $list->filterXPath('//*[@data-testid="cms-page-type-delete-recipe"]')->count(), 'No button to delete for who may not.');
        self::assertSame(0, $list->filterXPath('//*[@data-testid="cms-page-type-add"]')->count(), 'No form to add for who may not.');
        $edit = $this->openScreen(self::TYPES.'/recipe');
        self::assertSame(0, $edit->filterXPath('//form[contains(@action, "/recipe/model")]')->count(), 'No button to create the model for who may not.');
        $token = (string) $edit->filterXPath('//meta[@name="bo-token"]')->attr('content');
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token];

        self::assertSame(403, $this->sendRequest('POST', self::TYPES, ['page_type_create' => ['code' => 'news']], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe', ['page_type_edit' => ['title' => 'Changed']], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/fields/new', ['page_type_field' => ['kind' => 'text', 'label' => 'X', 'code' => 'x']], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/fields/servings', ['page_type_field' => ['kind' => 'text', 'label' => 'X']], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/fields/servings/delete', [], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/fields/servings/move/down', [], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/model', [], $server));
        self::assertSame(403, $this->sendRequest('POST', self::TYPES.'/recipe/delete', [], $server));

        self::assertFalse($this->typeRepository()->exists('news'));
        self::assertTrue($this->typeRepository()->exists('recipe'));
        self::assertNull($this->typeRepository()->modelOf('recipe'));
        self::assertSame(['servings'], $this->fieldCodes());
        self::assertSame('integer', $this->typeRepository()->details('recipe')->fields()->find('servings')?->kind->value);
    }

    public function testEveryChangeIsLoggedUnderTheRightOfTheSettings(): void
    {
        $this->beginActivityLog();

        self::assertSame(302, $this->submitCode('recipe'));
        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-save"]')->form();
        $form['page_type_edit[title]'] = 'Recette';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $form = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-field-submit"]')->form();
        $form['page_type_field[label]'] = 'Personnes';
        $form['page_type_field[code]'] = 'servings';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(302, $this->postOnTheScreen(self::TYPES.'/recipe', self::TYPES.'/recipe/fields/servings/delete'));
        self::assertSame(302, $this->deleteType('recipe'));

        $entries = array_values(array_filter($this->activityLogged(), static fn (array $entry): bool => str_contains($entry['message'], 'ype "recipe"')));
        self::assertSame(
            [['CREATE', 'Page type "recipe" added'], ['UPDATE', 'Page type "recipe" described'], ['UPDATE', 'Fields of the page type "recipe" changed'], ['UPDATE', 'Fields of the page type "recipe" changed'], ['DELETE', 'Page type "recipe" deleted']],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['message']], $entries),
        );
        self::assertSame(['admin.cms.settings'], array_values(array_unique(array_map(static fn (array $entry): string => $entry['resource'], $entries))));
    }

    private function submitCode(string $code): int
    {
        $form = $this->openScreen(self::TYPES)->filterXPath('//*[@data-testid="cms-page-type-add"]')->form();
        $form['page_type_create[code]'] = $code;

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    private function deleteType(string $code): int
    {
        return $this->postOnTheScreen(self::TYPES, self::TYPES.'/'.$code.'/delete');
    }

    private function createModelOf(string $code): int
    {
        return $this->postOnTheScreen(self::TYPES.'/'.$code, self::TYPES.'/'.$code.'/model');
    }

    /** POST to an address the screen has a form for, with the token that form carries. */
    private function postOnTheScreen(string $screen, string $action): int
    {
        $forms = $this->openScreen($screen)->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => parse_url((string) $form->attr('action'), \PHP_URL_PATH) === $action,
        );
        self::assertGreaterThan(0, $forms->count(), \sprintf('No form of the screen posts to %s.', $action));
        $token = $forms->first()->filterXPath('descendant-or-self::input[@name="_token"]');
        self::assertSame(1, $token->count(), \sprintf('The form posting to %s carries no token.', $action));

        return $this->sendRequest('POST', $action, ['_token' => (string) $token->attr('value')]);
    }

    /** The token carried by the form of the screen posting to the given address. */
    private function typeTokenOfTheForm(Crawler $screen, string $action): string
    {
        $forms = $screen->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => parse_url((string) $form->attr('action'), \PHP_URL_PATH) === $action,
        );
        self::assertGreaterThan(0, $forms->count(), \sprintf('No form of the screen posts to %s.', $action));

        return (string) $forms->first()->filterXPath('descendant-or-self::input[@name="_token"]')->attr('value');
    }

    /** @return list<string> */
    private function fieldCodes(): array
    {
        return array_map(static fn ($field): string => $field->code, $this->typeRepository()->details('recipe')->fields()->fields);
    }

    private function errorXPath(): string
    {
        return '//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ") or contains(concat(" ", normalize-space(@class), " "), " form-error-message ")]';
    }
}
