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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Tests\Contract\Admin\PageTypeScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The page types screen on a Symfony application, in the minimal layout of the bundle: the contract of the screen, and
 * what is this host's own: the model opens on its content editor, served here since lot 6F2; the sign-in; who may see it;
 * the navigation and the link of the settings.
 */
final class PageTypeScreenTest extends WebTestCase
{
    use PageTypeScreenContract;
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testTheModelOpensOnItsContentEditorInTheLanguageEdited(): void
    {
        $this->typeWriter()->add('recipe');
        [, $other] = $this->twoLocales();
        $screen = $this->openScreen(self::TYPES.'/recipe?edit_locale='.$other);
        $form = $screen->filterXPath('//form[contains(@action, "/recipe/model")]');

        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value')]));

        $model = $this->typeRepository()->modelOf('recipe');
        self::assertNotNull($model);
        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $model->id, $other), $this->lastLocation());
        self::assertSame(1, $this->openScreen($this->lastLocation())->filterXPath('//*[@data-testid="cms-page-content"]')->count(), 'The content editor of the model page opens.');
    }

    public function testTheCardOfTheModelLinksToItsContentEditorAndToItsSettings(): void
    {
        $this->typeWriter()->add('recipe');
        $this->postOnThePageOf('recipe');

        $card = $this->openScreen(self::TYPES.'/recipe')->filterXPath('//*[@data-testid="cms-page-type-model"]');

        $model = $this->typeRepository()->modelOf('recipe');
        self::assertNotNull($model);
        self::assertSame(1, $card->filterXPath('.//*[@data-testid="cms-page-type-model-content"]')->count());
        self::assertSame(1, $card->filterXPath(\sprintf('.//a[contains(@href, "/admin/cms/pages/%d/content?")]', $model->id))->count(), 'The content editor of the model, served here.');
        self::assertSame(1, $card->filterXPath(\sprintf('.//a[contains(@href, "/admin/cms/pages/%d?")]', $model->id))->count(), 'The link to the settings and fields of the model stays.');
    }

    public function testEveryLinkAndFormOfTheEditScreenCarriesTheLocaleBeingEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $this->typeWriter()->add('recipe');
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'a', 'kind' => 'text', 'label' => 'A']);
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'b', 'kind' => 'text', 'label' => 'B']);
        $this->typeWriter()->saveField('recipe', null, $first, ['code' => 'c', 'kind' => 'text', 'label' => 'C']);

        $before = $this->openScreen(self::TYPES.'/recipe?edit_locale='.$other);
        self::assertStringContainsString('edit_locale='.$other, (string) $before->filterXPath('//form[contains(@action, "/recipe/model")]')->attr('action'), 'The form that creates the model keeps the language.');
        $edited = $this->openScreen(self::TYPES.'/recipe/fields/a?edit_locale='.$other);
        self::assertSame(self::TYPES.'/recipe?edit_locale='.$other, $edited->filterXPath('//main//a[contains(., "Cancel")]')->attr('href'), 'Cancelling an edit keeps the language.');
        $this->postOnThePageOf('recipe');

        $screen = $this->openScreen(self::TYPES.'/recipe?edit_locale='.$other);

        $addresses = array_merge(
            $screen->filterXPath('//main//a[@href][not(ancestor::*[@data-testid="cms-language-switcher"])]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            $screen->filterXPath('//main//form[@action]')->each(static fn (Crawler $form): string => (string) $form->attr('action')),
        );
        $screenAddresses = array_values(array_filter($addresses, static fn (string $address): bool => str_starts_with($address, '/admin/cms/settings/page-types') || str_starts_with($address, '/admin/cms/pages/')));
        self::assertGreaterThanOrEqual(12, \count($screenAddresses), 'The back link, the model links and form, the move, edit and delete of three fields, the forms.');

        foreach ($screenAddresses as $address) {
            self::assertStringContainsString('edit_locale='.$other, $address);
            self::assertStringNotContainsString('edit_language_id', $address);
        }

        self::assertSame(0, $screen->filterXPath('//*[contains(@href, "edit_language_id") or contains(@action, "edit_language_id")]')->count());
        self::assertSame(1, $screen->filterXPath('//main//*[@data-testid="cms-language-switcher"]//a[@aria-current]')->count(), 'The switcher of the host marks the language being edited.');
        self::assertSame('cms-language-'.$other, $screen->filterXPath('//*[@data-testid="cms-language-switcher"]//a[@aria-current]')->attr('data-testid'));
    }

    public function testAHostWithNoItemAsksNothingOfWhatATemplateAppliesTo(): void
    {
        $this->typeWriter()->add('recipe');

        self::assertSame(0, $this->openScreen(self::TYPES.'/recipe')->filterXPath('//input[contains(@name, "appliesTo")]')->count());
    }

    public function testOnlyWhoMayOpenTheSettingsSeesPageTemplatesInTheNavigation(): void
    {
        self::assertSame(1, $this->openScreen('/admin/cms/pages')->filterXPath('//*[@data-testid="bo-nav-cms"]//a[@href="'.self::TYPES.'"]')->count());

        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        self::assertSame(0, $this->openScreen('/admin/cms/pages')->filterXPath('//*[@data-testid="bo-nav-cms"]//a[@href="'.self::TYPES.'"]')->count(), 'An editor has no right on the settings: no entry.');
    }

    public function testThePageTemplatesAreInTheNavigationAndTheSettingsLinkToThem(): void
    {
        $screen = $this->openScreen(self::TYPES);
        $links = $screen->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        $paths = $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        self::assertContains(self::TYPES, $paths, 'The entry of the navigation.');
        $position = (int) array_search(self::TYPES, $paths, true);
        self::assertStringContainsString('active', (string) $links->eq($position)->attr('class'));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="bo-nav-cms"]//a[contains(concat(" ", normalize-space(@class), " "), " active ")]')->count(), 'The settings are not lit as well: the screen is under them.');

        $settings = $this->openScreen('/admin/cms/settings');
        self::assertSame(1, $settings->filterXPath('//*[@data-testid="cms-settings-page-types"]')->count(), 'The settings link to the screen.');
        self::assertSame(self::TYPES, $settings->filterXPath('//*[@data-testid="cms-settings-page-types"]')->attr('href'));
    }

    public function testTheNavigationOfTheHostListsTheScreensItServes(): void
    {
        $paths = $this->openScreen(self::TYPES)->filterXPath('//*[@data-testid="bo-nav-cms"]//a')->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH));

        self::assertSame(['/admin/cms/pages', self::TYPES, '/admin/cms/tags', '/admin/cms/zones/header', '/admin/cms/menus', '/admin/cms/forms', '/admin/cms/media', '/admin/cms/components', '/admin/cms/skills', '/admin/cms/styles', '/admin/cms/transfer', '/admin/cms/settings', '/admin/cms/documentation'], array_values(array_filter($paths, static fn (string $path): bool => str_starts_with($path, '/admin/cms'))), 'The screens served, in the order of the navigation.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::TYPES, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path='.self::TYPES);
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', self::TYPES);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorWhoHasNoRightOnTheSettingsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        $this->client->request('GET', self::TYPES);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAWriteWithoutTheTokenOfTheScreensIsRefused(): void
    {
        $form = $this->openScreen(self::TYPES)->filterXPath('//*[@data-testid="cms-page-type-add"]')->form();
        $form['page_type_create[code]'] = 'recipe';
        $values = $form->getPhpValues();
        unset($values['_token']);

        self::assertSame(403, $this->sendRequest('POST', $form->getUri(), $values));

        self::assertFalse($this->typeRepository()->exists('recipe'));
    }

    protected function signInAsViewerOfTheSettings(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer-settings', 'viewer', ['ROLE_CMS_SETTINGS_VIEW']), 'main');
    }

    protected function pageRows(): PageRows
    {
        return $this->testService(PageRows::class);
    }

    protected function typeRepository(): PageTypeRepository
    {
        return $this->testService(PageTypeRepository::class);
    }

    protected function typeWriter(): PageTypeWriter
    {
        return $this->testService(PageTypeWriter::class);
    }

    private function postOnThePageOf(string $code): void
    {
        $form = $this->openScreen(self::TYPES.'/'.$code)->filterXPath('//form[contains(@action, "/'.$code.'/model")]');

        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value')]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function testService(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function clean(): void
    {
        foreach ([DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTypeRows::TEXTS, DbalPageTypeRows::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
