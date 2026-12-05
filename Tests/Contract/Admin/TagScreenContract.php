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

use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The tags screen, requested over HTTP through the whole kernel by an administrator: what it shows, what each gesture
 * stores, what is refused. It asserts on the `data-testid` of the screen and on what the ports hold, never on a count
 * of fields, and selects by XPath (a Symfony application has no CSS selector component), so any layout that carries the testids plays it: Thelia (the layout of its back office) and a Symfony
 * application (the minimal layout of the bundle). This is the pattern of the screens of lots 6B to 6F: one contract
 * per screen, a host-only test for what only one host has.
 */
trait TagScreenContract
{
    private const string TAG_SCREEN = '/admin/cms/tags';

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * A request sent as a script or a form of the same site would; the status of the answer.
     *
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    /** The screen the last request answered with. */
    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    /** The access of the administrator signed in is cut down to the view of the pages. */
    abstract protected function signInAsViewerOfPages(): void;

    abstract protected function tagRows(): PageTagRows;

    abstract protected function pageRows(): PageRows;

    public function testTheScreenListsTheTagsWithTheirPages(): void
    {
        $tag = $this->givenTag('Recette');
        $other = $this->givenTag('Actualité');
        $this->pageRows()->create(new NewPage(tagId: $tag->id));

        $screen = $this->openScreen(self::TAG_SCREEN);

        self::assertSame('Recette', trim($screen->filterXPath(\sprintf('//*[@data-testid="cms-tag-edit-%d"]', $tag->id))->text('')));
        self::assertSame('1', trim($screen->filterXPath(\sprintf('//*[@data-testid="cms-tag-pages-%d"]', $tag->id))->text('')));
        self::assertSame(1, $screen->filterXPath(\sprintf('//*[@data-testid="cms-tag-row-%d"]', $other->id))->count());
    }

    public function testATagIsAdded(): void
    {
        self::assertSame(302, $this->submitName('Recette'));

        self::assertNotNull($this->tagNamed('Recette'));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'The flash tells it.');
    }

    public function testABlankNameIsRefused(): void
    {
        $before = \count($this->tagRows()->all());

        self::assertSame(200, $this->submitName('   '));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath('//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ") or contains(concat(" ", normalize-space(@class), " "), " form-error-message ")]')->count(), 'The refusal is shown on the field.');
        self::assertCount($before, $this->tagRows()->all());
    }

    public function testANameTooLongIsRefused(): void
    {
        $before = \count($this->tagRows()->all());

        self::assertSame(200, $this->submitName(str_repeat('é', 300)));

        self::assertGreaterThan(0, $this->lastScreen()->filterXPath('//*[contains(concat(" ", normalize-space(@class), " "), " invalid-feedback ")]')->count(), 'The refusal is shown on the field.');
        self::assertCount($before, $this->tagRows()->all());
    }

    public function testTheFormsAreDrawnInTheFormThemeOfTheScreens(): void
    {
        $tag = $this->givenTag('Recette');

        $screen = $this->openScreen(\sprintf('%s/%d', self::TAG_SCREEN, $tag->id));

        self::assertSame(1, $screen->filterXPath('//input[@name="page_tag[name]"][contains(concat(" ", normalize-space(@class), " "), " form-control ")]')->count(), 'The field carries the class of the theme.');
    }

    public function testATagTheSiteHasIsNotAddedTwice(): void
    {
        $this->givenTag('Recette');

        self::assertSame(200, $this->submitName('recette'));

        self::assertCount(1, array_filter($this->tagRows()->all(), static fn (StoredTag $tag): bool => 'recette' === mb_strtolower($tag->name)));
    }

    public function testATagIsRenamed(): void
    {
        $tag = $this->givenTag('Recette');
        $form = $this->openScreen(\sprintf('%s/%d', self::TAG_SCREEN, $tag->id))->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $form['page_tag[name]'] = 'Recettes';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        self::assertSame('Recettes', $this->tagRows()->find($tag->id)?->name);
    }

    public function testATagIsAddedInAColorOfItsOwnWithTheTextChosen(): void
    {
        $form = $this->openScreen(self::TAG_SCREEN)->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = 'Recette';
        $form['page_tag[color][colored]']->tick();
        $form['page_tag[color][background]'] = '#DC4A7B';
        $form['page_tag[color][automatic_text]']->untick();
        $form['page_tag[color][text]'] = '#ffffff';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));

        $tag = $this->tagNamed('Recette');
        self::assertNotNull($tag);
        self::assertSame('#dc4a7b', $tag->color);
        self::assertSame('#ffffff', $tag->textColor);
        $badge = $this->openScreen(self::TAG_SCREEN)->filterXPath(\sprintf('//*[@data-testid="cms-tag-badge-%d"]', $tag->id));
        self::assertSame('background-color: #dc4a7b; color: #ffffff;', $badge->attr('style'));
        self::assertStringNotContainsString(PageTagColor::NO_COLOR_BADGE, (string) $badge->attr('class'));
    }

    public function testATagIsRecoloredThenLosesItsColor(): void
    {
        $tag = $this->givenTag('Recette');
        $url = \sprintf('%s/%d', self::TAG_SCREEN, $tag->id);

        $form = $this->openScreen($url)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        self::assertFalse($form['page_tag[color][colored]']->hasValue(), 'A tag without a color has the box unticked.');
        $form['page_tag[color][colored]']->tick();
        $form['page_tag[color][background]'] = '#007040';

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        $stored = $this->tagRows()->find($tag->id);
        self::assertNotNull($stored);
        self::assertSame('#007040', $stored->color);
        self::assertNull($stored->textColor, 'The text is left to the contrast.');
        $badge = $this->openScreen(self::TAG_SCREEN)->filterXPath(\sprintf('//*[@data-testid="cms-tag-badge-%d"]', $tag->id));
        self::assertSame('background-color: #007040; color: #ffffff;', $badge->attr('style'));

        $form = $this->openScreen($url)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        self::assertTrue($form['page_tag[color][colored]']->hasValue(), 'The screen shows the color the tag has.');
        self::assertSame('#007040', $form['page_tag[color][background]']->getValue());
        $form['page_tag[color][colored]']->untick();

        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertNull($this->tagRows()->find($tag->id)?->color);
        $badge = $this->openScreen(self::TAG_SCREEN)->filterXPath(\sprintf('//*[@data-testid="cms-tag-badge-%d"]', $tag->id));
        self::assertStringContainsString(PageTagColor::NO_COLOR_BADGE, (string) $badge->attr('class'));
    }

    public function testACodeThatIsNotAColorIsRefused(): void
    {
        $tag = $this->givenTag('Recette');
        $form = $this->openScreen(\sprintf('%s/%d', self::TAG_SCREEN, $tag->id))->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $values = $form->getPhpValues();
        $values['page_tag']['color'] = ['colored' => '1', 'background' => '#ff00ff;x:y', 'automatic_text' => '1', 'text' => '#ffffff'];

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $values));
        self::assertNull($this->tagRows()->find($tag->id)?->color);
    }

    public function testATagIsDeletedAndItsPagesDetached(): void
    {
        $tag = $this->givenTag('Recette');
        $page = $this->pageRows()->create(new NewPage(tagId: $tag->id));
        $screen = $this->openScreen(self::TAG_SCREEN);
        $action = \sprintf('%s/%d/delete', self::TAG_SCREEN, $tag->id);

        self::assertSame(302, $this->sendRequest('POST', $action, ['_token' => $this->tagTokenOfTheForm($screen, $action)]));

        self::assertNull($this->tagNamed('Recette'));
        self::assertNull($this->pageRows()->find($page)?->tagId);
        self::assertStringContainsString('1', $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->text(''));
    }

    public function testATagThatDoesNotExistAnswers404(): void
    {
        $token = $this->tagTokenOfTheScripts($this->openScreen(self::TAG_SCREEN));

        self::assertSame(404, $this->sendRequest('POST', self::TAG_SCREEN.'/999999999/delete', [], [...$this->scriptRequest(), 'HTTP_X_CSRF_TOKEN' => $token]));
        self::assertSame(404, $this->sendRequest('GET', self::TAG_SCREEN.'/999999999'));
    }

    public function testSeeingTheTagsIsNotTheRightToChangeThem(): void
    {
        $tag = $this->givenTag('Recette');
        $this->signInAsViewerOfPages();

        $screen = $this->openScreen(self::TAG_SCREEN);
        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-tag-add"]')->count(), 'No form to add for who may not create.');
        self::assertSame(0, $screen->filterXPath(\sprintf('//*[@data-testid="cms-tag-delete-%d"]', $tag->id))->count(), 'No button to delete for who may not.');
        self::assertSame(0, $screen->filterXPath(\sprintf('//a[@data-testid="cms-tag-edit-%d"]', $tag->id))->count(), 'No link to edit for who may not.');
        $token = $this->tagTokenOfTheScripts($screen);
        $server = [...$this->scriptRequest(), 'HTTP_X_CSRF_TOKEN' => $token];

        self::assertSame(403, $this->sendRequest('POST', self::TAG_SCREEN, ['page_tag' => ['name' => 'Actualité']], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d', self::TAG_SCREEN, $tag->id), ['page_tag' => ['name' => 'Renommée']], $server));
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', self::TAG_SCREEN, $tag->id), [], $server));

        self::assertNull($this->tagNamed('Actualité'));
        self::assertSame('Recette', $this->tagNamed('Recette')?->name);
    }

    /**
     * What a script of the screens adds to a request of the same site.
     *
     * @return array<string, string>
     */
    private function scriptRequest(): array
    {
        return ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
    }

    private function submitName(string $name): int
    {
        $form = $this->openScreen(self::TAG_SCREEN)->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = $name;

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    private function givenTag(string $name): StoredTag
    {
        return $this->tagRows()->add($name, null, null);
    }

    private function tagNamed(string $name): ?StoredTag
    {
        return $this->tagRows()->findByName($name);
    }

    /** The token carried by the form of the screen posting to the given address. */
    private function tagTokenOfTheForm(Crawler $screen, string $action): string
    {
        $forms = $screen->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => parse_url((string) $form->attr('action'), \PHP_URL_PATH) === $action,
        );

        self::assertGreaterThan(0, $forms->count(), \sprintf('No form of the screen posts to %s.', $action));
        $token = $forms->first()->filterXPath('descendant-or-self::input[@name="_token"]');
        self::assertSame(1, $token->count(), \sprintf('The form posting to %s carries no token.', $action));

        return (string) $token->attr('value');
    }

    /** The token the layout gives the scripts of the screen. */
    private function tagTokenOfTheScripts(Crawler $screen): string
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');

        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return (string) $meta->attr('content');
    }
}
