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

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Admin\FormScreenContract;

/**
 * The screens of the forms on a Symfony application, in the minimal layout of the bundle: the contract of the screens,
 * and what is this host's own (the validator, the switcher of the bundle).
 */
final class FormScreenTest extends WebTestCase
{
    use FormScreenContract;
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

    public function testTheValidatorOfTheFrameworkIsOnAndRefusesABlankRequiredValueThroughTheKernel(): void
    {
        self::assertTrue(self::getContainer()->has('validator'), 'symfony/validator is installed and validation is enabled.');

        $form = $this->openScreen('/admin/cms/forms/new')->filterXPath('//*[@data-testid="cms-form-settings-submit"]')->form();
        $form['cms_form[title]'] = '';
        $form['cms_form[code]'] = 'blank-through-the-kernel';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()), 'A blank title is sent back to the form.');

        $message = $this->lastScreen()->filterXPath('//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ")]')->text('');
        self::assertStringContainsString('should not be blank', $message, 'The message is the one of the NotBlank constraint of the core form type.');
        self::assertNull($this->formRows()->formByCode('blank-through-the-kernel'));
    }

    public function testTheSwitcherOfTheBundleOffersTheActiveLanguagesAndMarksTheOneBeingEdited(): void
    {
        $id = $this->formRows()->addForm(new \OpenStudio\CmsBundle\Form\Storage\FormValues(code: 'switch-form'), []);

        $screen = $this->openScreen('/admin/cms/forms/'.$id.'/fields/new?edit_locale=en_US&extra=kept');

        $links = $screen->filterXPath('//*[@data-testid="cms-language-switcher"]//a');
        self::assertSame(['cms-language-fr_FR', 'cms-language-en_US'], $links->each(static fn ($link): string => (string) $link->attr('data-testid')), 'The active languages, and not the one that is switched off.');
        self::assertSame(['Français', 'English'], $links->each(static fn ($link): string => (string) $link->attr('title')), 'Each language is named in full.');
        self::assertSame('true', $screen->filterXPath('//*[@data-testid="cms-language-en_US"]')->attr('aria-current'));
        self::assertNull($screen->filterXPath('//*[@data-testid="cms-language-fr_FR"]')->attr('aria-current'));
        $href = (string) $screen->filterXPath('//*[@data-testid="cms-language-fr_FR"]')->attr('href');
        self::assertStringContainsString('/admin/cms/forms/'.$id.'/fields/new', $href);
        self::assertStringContainsString('edit_locale=fr_FR', $href);
        self::assertStringContainsString('extra=kept', $href, 'The rest of the query is kept.');
        self::assertStringNotContainsString('en_US', $href);
    }

    public function testFollowingTheSwitcherEditsTheOtherLanguage(): void
    {
        $id = $this->formRows()->addForm(
            new \OpenStudio\CmsBundle\Form\Storage\FormValues(code: 'switch-two'),
            ['fr_FR' => new \OpenStudio\CmsBundle\Form\Storage\FormTexts(title: 'Bonjour'), 'en_US' => new \OpenStudio\CmsBundle\Form\Storage\FormTexts(title: 'Hello')],
        );
        $screen = $this->openScreen('/admin/cms/forms/'.$id.'?edit_locale=en_US');
        self::assertSame('Hello', $screen->filterXPath('//input[@name="cms_form[title]"]')->attr('value'));

        $other = $this->openScreen((string) $screen->filterXPath('//*[@data-testid="cms-language-fr_FR"]')->attr('href'));

        self::assertSame('Bonjour', $other->filterXPath('//input[@name="cms_form[title]"]')->attr('value'));
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/admin/cms/forms', [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/forms');
    }

    protected function formRows(): FormRows
    {
        $rows = self::getContainer()->get('test.'.FormRows::class);
        self::assertInstanceOf(FormRows::class, $rows);

        return $rows;
    }

    protected function pageRows(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(PageRows::class, $rows);

        return $rows;
    }

    private function clean(): void
    {
        foreach ([DbalFormRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
