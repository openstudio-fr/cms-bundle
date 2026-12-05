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

namespace OpenStudio\CmsBundle\Tests\Contract\Partial;

use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Partial\Definition\FormPartial;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * The sources of the pickers that hold no shop (`admin.cms.partials.sources.{menus,forms,icons}`) and the render of a
 * block (`admin.cms.partials.render`), requested over HTTP through the whole kernel: what each source lists and how it
 * names it, what the render answers, and the rights that read them. Played by Thelia and by a Symfony application.
 */
trait PartialSourcesContract
{
    private const string SOURCES = '/admin/cms/partials/sources/';

    private const string RENDER = '/admin/cms/partials/render';

    abstract protected function menuWriter(): CmsMenuWriter;

    abstract protected function formWriter(): CmsFormWriter;

    abstract protected function menuRepository(): CmsMenuRepository;

    abstract protected function formRepository(): CmsFormRepository;

    /** Keeps a drawing as an icon of the media library under this name (the name without its `cms:` prefix). */
    abstract protected function storeLibraryIcon(string $name): void;

    /**
     * A request as the administrator signed in sends it, a script's way.
     *
     * @param ?array<string, mixed> $payload a JSON body, sent with the token of the back office
     *
     * @return array{status: int, body: string, type: ?string}
     */
    abstract protected function ask(string $method, string $url, ?array $payload = null, bool $withToken = true): array;

    abstract protected function browseAsAnonymous(): void;

    abstract protected function signInHoldingNothing(): void;

    abstract protected function signInHoldingOnlyTheView(string $resource): void;

    /** @return array{string, string} two locales the host serves */
    abstract protected function twoPageLocales(): array;

    public function testTheMenuSourceListsTheSharedMenusByTitleInTheLanguageAsked(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $titled = $this->menuWriter()->saveMenu(null, $first, 'source-titled', 'Source titled');
        $this->menuWriter()->saveMenu(null, $second, 'source-other-language', 'Source other language');
        $this->menuWriter()->saveMenu(null, $first, 'source-both', 'Source both in first');
        $both = $this->menuNamed('source-both');
        $this->menuWriter()->saveMenu($both, $second, 'source-both', 'Source both in second');

        $inFirst = $this->namesOf('menus', ['locale' => $first]);
        $inSecond = $this->namesOf('menus', ['locale' => $second]);

        self::assertContains('Source titled', $inFirst);
        self::assertContains('source-other-language', $inFirst, 'A menu with no title in the language is named by its code.');
        self::assertContains('Source other language', $inSecond);
        self::assertContains('source-titled', $inSecond);
        self::assertContains('Source both in first', $inFirst);
        self::assertContains('Source both in second', $inSecond, 'Each language reads its own title.');
        self::assertNotContains('Source both in second', $inFirst);
        self::assertSame($titled, $this->menuNamed('source-titled')->id);
        self::assertContains($titled, array_column($this->items('menus', ['locale' => $first]), 'id'));
    }

    public function testALanguageTheHostDoesNotOfferIsReadLikeNoLanguageAtAll(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $this->menuWriter()->saveMenu(null, $first, 'source-unknown-language', 'Source unknown language');
        $this->menuWriter()->saveMenu($this->menuNamed('source-unknown-language'), $second, 'source-unknown-language', 'Source unknown language in second');
        $this->formCalled('source-unknown-language-form', 'Source unknown language form', $first);

        foreach (['menus', 'forms'] as $source) {
            self::assertSame($this->namesOf($source, []), $this->namesOf($source, ['locale' => 'xx_XX']), $source.': the language of the request is read, never the one the browser sent.');
        }
    }

    public function testTheMenuSourceLeavesOutTheMenuOfALanguageOfItsOwn(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $shared = $this->menuWriter()->saveMenu(null, $first, 'source-detached', 'Source detached');
        $own = $this->menuWriter()->detach('source-detached', $second);

        self::assertNotSame($shared, $own->id);

        $ids = array_column($this->items('menus', ['locale' => $second]), 'id');

        self::assertContains($shared, $ids);
        self::assertNotContains($own->id, $ids, 'The menu a language keeps for itself is picked through its shared one.');
        self::assertSame(1, \count(array_filter($this->items('menus', ['locale' => $second]), static fn (array $row): bool => 'source-detached' === $row['name'] || 'Source detached' === $row['name'])));
    }

    public function testTheFormSourceListsTheFormsByTitleOrByCode(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $titled = $this->formCalled('source-titled-form', 'Source titled form', $first);
        $untitled = $this->formCalled('source-untitled-form', '', $first);
        $elsewhere = $this->formCalled('source-elsewhere-form', 'Source elsewhere form', $second);

        $rows = [];

        foreach ($this->items('forms', ['locale' => $first]) as $row) {
            $rows[$row['id']] = $row['name'];
        }

        self::assertSame('Source titled form', $rows[$titled]);
        self::assertSame('source-untitled-form', $rows[$untitled], 'A form with no title is named by its code.');
        self::assertSame('source-elsewhere-form', $rows[$elsewhere], 'A title is read in the language asked, never borrowed from another.');
        self::assertSame('Source elsewhere form', array_column($this->items('forms', ['locale' => $second]), 'name', 'id')[$elsewhere]);
    }

    public function testTheFormSourceLeavesOutAFormThatWasDeleted(): void
    {
        $locale = $this->twoPageLocales()[0];
        $kept = $this->formCalled('source-kept-form', 'Source kept form', $locale);
        $gone = $this->formCalled('source-gone-form', 'Source gone form', $locale);
        $this->formWriter()->delete($this->formNamed('source-gone-form'));

        $ids = array_column($this->items('forms', ['locale' => $locale]), 'id');

        self::assertContains($kept, $ids);
        self::assertNotContains($gone, $ids);
    }

    public function testTheIconSourceListsTheIconsOfTheLibraryUnderTheCmsGroup(): void
    {
        $this->storeLibraryIcon('source-listed');

        $rows = $this->items('icons', []);
        $own = array_values(array_filter($rows, static fn (array $row): bool => 'cms:source-listed' === $row['name']));

        self::assertCount(1, $own);
        self::assertSame(['name', 'label', 'group', 'set', 'preview'], array_keys($own[0]));
        self::assertSame('cms', $own[0]['group']);
        self::assertSame('', $own[0]['set'], 'A library icon belongs to no set.');
        self::assertSame('Source listed', $own[0]['label']);
        self::assertStringStartsWith('data:image/svg+xml;base64,', $own[0]['preview'], 'A picture for an <img>, never markup.');
        self::assertSame([], array_diff(array_column($rows, 'group'), ['theme', 'cms']), 'Two groups at most: the theme (where the host has one) and the library.');
    }

    public function testARenderAnswersTheMarkupOfAKnownBlock(): void
    {
        $locale = $this->twoPageLocales()[0];
        $form = $this->formCalled('render-form', 'Render form title', $locale);

        $answer = $this->ask('POST', self::RENDER, ['name' => FormPartial::NAME, 'props' => ['form' => $form], 'locale' => $locale]);
        $json = $this->json($answer);

        self::assertSame(200, $answer['status']);
        self::assertStringStartsWith('application/json', (string) $answer['type']);
        self::assertSame(['html'], array_keys($json));
        self::assertStringContainsString('Render form title', $json['html']);
    }

    public function testARenderOfAnUnknownBlockIsANotFoundWithItsReason(): void
    {
        $answer = $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []]);

        self::assertSame(404, $answer['status']);
        self::assertSame(['error'], array_keys($this->json($answer)));
        self::assertStringContainsString('no-such-block', $this->json($answer)['error']);
    }

    public function testARenderWithoutTheSettingOfABlockAnswersNothingAndSaysWhy(): void
    {
        $answer = $this->ask('POST', self::RENDER, ['name' => FormPartial::NAME, 'props' => []]);
        $json = $this->json($answer);

        self::assertSame(200, $answer['status'], 'A block just dropped on the page has no settings yet: not an error.');
        self::assertSame('', $json['html']);
        self::assertStringContainsString('Form', $json['notice']);
    }

    public function testARenderInALanguageTheHostDoesNotOfferFallsBackToTheDefaultOne(): void
    {
        $locale = $this->twoPageLocales()[0];
        $form = $this->formCalled('render-fallback-form', 'Render fallback title', $locale);

        $json = $this->json($this->ask('POST', self::RENDER, ['name' => FormPartial::NAME, 'props' => ['form' => $form], 'locale' => 'xx_XX']));

        self::assertStringContainsString('Render fallback title', $json['html'], 'The default language of the host is read.');
    }

    public function testARenderReadsTheLanguageOfThePayload(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $form = $this->formCalled('render-language-form', 'Render language title', $second);

        $inSecond = $this->json($this->ask('POST', self::RENDER, ['name' => FormPartial::NAME, 'props' => ['form' => $form], 'locale' => $second]));
        $inFirst = $this->json($this->ask('POST', self::RENDER, ['name' => FormPartial::NAME, 'props' => ['form' => $form], 'locale' => $first]));

        self::assertStringContainsString('Render language title', $inSecond['html'], 'The title exists in this language only.');
        self::assertStringNotContainsString('Render language title', $inFirst['html'], 'A form with no title in the language asked has none to show.');
    }

    public function testARenderWithoutTheTokenOfTheBackOfficeIsRefused(): void
    {
        self::assertSame(403, $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []], withToken: false)['status']);
    }

    public function testAnAnonymousVisitorIsRefusedEverySourceAndTheRender(): void
    {
        $this->browseAsAnonymous();

        foreach (['menus', 'forms', 'icons'] as $source) {
            self::assertSame(403, $this->ask('GET', self::SOURCES.$source)['status'], $source);
        }

        self::assertSame(403, $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []], withToken: false)['status']);
    }

    public function testAnAdministratorWithoutTheRightsIsRefusedEverySourceAndTheRender(): void
    {
        $token = $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []]);
        self::assertSame(404, $token['status'], 'Control: the administrator of the host reads it.');

        $this->signInHoldingNothing();

        foreach (['menus', 'forms', 'icons'] as $source) {
            self::assertSame(403, $this->ask('GET', self::SOURCES.$source)['status'], $source);
        }

        self::assertSame(403, $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []])['status']);
    }

    public function testTheSourcesAreReadByWhoeverOpensOneOfTheScreensThatUseThemButTheRenderNeedsThePages(): void
    {
        $this->signInHoldingOnlyTheView(CmsResources::MENU);

        foreach (['menus', 'forms', 'icons'] as $source) {
            self::assertSame(200, $this->ask('GET', self::SOURCES.$source)['status'], $source);
        }

        self::assertSame(403, $this->ask('POST', self::RENDER, ['name' => 'no-such-block', 'props' => []])['status'], 'The render executes templates: it asks the right of the pages.');
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return list<array<string, mixed>>
     */
    private function items(string $source, array $query): array
    {
        $answer = $this->ask('GET', self::SOURCES.$source.([] === $query ? '' : '?'.http_build_query($query)));
        self::assertSame(200, $answer['status'], $source);
        self::assertStringStartsWith('application/json', (string) $answer['type']);

        return json_decode($answer['body'], true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return list<string>
     */
    private function namesOf(string $source, array $query): array
    {
        return array_column($this->items($source, $query), 'name');
    }

    /**
     * @param array{status: int, body: string, type: ?string} $answer
     *
     * @return array<string, mixed>
     */
    private function json(array $answer): array
    {
        return json_decode($answer['body'], true, flags: \JSON_THROW_ON_ERROR);
    }

    private function menuNamed(string $code): StoredMenu
    {
        return $this->menuRepository()->findByCode($code) ?? throw new \LogicException('No menu '.$code);
    }

    private function formNamed(string $code): StoredForm
    {
        foreach ($this->formRepository()->liveForms() as $form) {
            if ($code === $form->code) {
                return $form;
            }
        }

        throw new \LogicException('No form '.$code);
    }

    private function formCalled(string $code, string $title, string $locale): int
    {
        return $this->formWriter()->save(null, $locale, new FormSettings(
            code: $code,
            active: true,
            recipients: '',
            storeSubmissions: false,
            retentionDays: 365,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: $title,
            description: '',
            submitLabel: '',
            successMessage: '',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
    }
}
