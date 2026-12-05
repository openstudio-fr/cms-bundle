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

use Symfony\Component\DomCrawler\Crawler;

/**
 * The menu screens, requested over HTTP through the whole kernel by an administrator: the list, creating a menu (a code
 * already taken refused), the title of a menu per language, the entries (a page by its number, an address, a heading),
 * editing, nesting (three levels, a fourth refused), moving, placing, hiding an entry with what is under it, deleting
 * one, a page in the bin and a number nothing has refused with their reasons, a language given a menu of its own,
 * realigned on another menu and sent back to the shared one, the deletion of a menu, the unknown menus and entries, the
 * right to see that is not the right to change, the token, and the locale every link carries. What a host adds
 * (the kinds of the catalogue, the navigation, the sign-in, the menu drawn by the front) stays in the test of its host.
 *
 * The host test class empties the menus before each case.
 */
trait MenuScreenContract
{
    private const string LIST = '/admin/cms/menus';

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function lastLocation(): string;

    abstract protected function lastStatus(): int;

    abstract protected function lastBody(): string;

    /** The access of the administrator signed in is cut down to the view of the menus. */
    abstract protected function signInAsViewerOfTheMenus(): void;

    /**
     * The language the screens open in, then another one the site offers.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function twoLocales(): array;

    /** A page of the site, in the bin when asked; its number. */
    abstract protected function givenAPage(string $title, bool $binned = false): int;

    public function testTheListIsEmptyAtFirstAndOffersTheFirstMenu(): void
    {
        $list = $this->openScreen(self::LIST);

        self::assertSame([], $this->menuIds($list));
        self::assertSame(1, $list->filterXPath('//main//a[contains(@href, "/admin/cms/menus/new")][contains(@class, "btn-primary")][not(contains(@class, "btn-sm"))]')->count(), 'Create the first menu.');
    }

    public function testAMenuIsCreatedFromItsCodeAndTitleAndListedWithItsEntryCount(): void
    {
        $id = $this->createMenu('primary', 'Primary menu');

        $list = $this->openScreen(self::LIST);
        self::assertSame([$id], $this->menuIds($list));
        self::assertStringContainsString('Primary menu', $list->filterXPath('//*[@data-testid="cms-menu-row-'.$id.'"]')->text());
        self::assertSame('primary', trim($list->filterXPath('//*[@data-testid="cms-menu-row-'.$id.'"]//code')->text()));
        self::assertSame('0', trim($list->filterXPath('//*[@data-testid="cms-menu-entries-'.$id.'"]')->text()));
        self::assertSame(1, $this->openScreen(self::LIST.'/'.$id)->filterXPath('//input[@name="cms_menu[code]"]')->count(), 'The menu opens.');
    }

    public function testACodeAlreadyTakenIsRefusedAndNothingIsCreated(): void
    {
        $this->createMenu('taken', 'First');

        $this->submitMenuForm(self::LIST.'/new', ['code' => 'taken', 'title' => 'Second']);

        self::assertSame(200, $this->lastStatus());
        self::assertStringContainsString('Another menu already uses this code', $this->lastScreen()->text());
        self::assertCount(1, $this->menuIds($this->openScreen(self::LIST)));
    }

    public function testTheTitleOfAMenuIsWrittenPerLanguage(): void
    {
        [$first, $other] = $this->twoLocales();
        $id = $this->createMenu('titles', 'Titre un', $first);

        $this->submitMenuForm(self::LIST.'/'.$id.'?edit_locale='.$other, ['title' => 'Title two']);
        self::assertSame(302, $this->lastStatus());
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        self::assertStringContainsString('Title two', $this->openScreen(self::LIST.'?edit_locale='.$other)->text());
        self::assertStringContainsString('Titre un', $this->openScreen(self::LIST.'?edit_locale='.$first)->text());
        self::assertSame('Titre un', $this->openScreen(self::LIST.'/'.$id.'?edit_locale='.$first)->filterXPath('//input[@name="cms_menu[title]"]')->attr('value'));
    }

    public function testAnEntryIsAddedForEachKindTheScreenOffersAndOpensAgainWithItsValues(): void
    {
        $menu = $this->createMenu('entries', 'Entries');
        $page = $this->givenAPage('Menu page');

        $form = $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//input[@name="cms_menu_item[pageId]"]');
        self::assertSame('/admin/cms/partials/sources/pages', parse_url((string) $form->attr('data-cms-picker'), \PHP_URL_PATH), 'The page is searched in the page source.');

        $this->addEntry($menu, ['targetType' => 'page', 'pageId' => (string) $page, 'label' => 'The page']);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => 'https://example.org/a', 'label' => 'The address']);
        $this->addEntry($menu, ['targetType' => 'none', 'label' => 'The heading']);

        $rows = $this->rows($menu);
        self::assertSame(['The page', 'The address', 'The heading'], array_column($rows, 'label'));
        self::assertSame([1, 1, 1], array_column($rows, 'depth'));

        $edit = $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$rows[0]['id']);
        self::assertSame((string) $page, $edit->filterXPath('//input[@name="cms_menu_item[pageId]"]')->attr('value'));
        self::assertSame('page', $edit->filterXPath('//select[@name="cms_menu_item[targetType]"]/option[@selected]')->attr('value'));
        self::assertSame('3', (string) $this->menuEntryCount($menu), 'The list counts the entries.');
        self::assertSame(1, preg_match('#menu-editor\.js\?v=[0-9a-f]{12}"#', $this->openScreen(self::LIST.'/'.$menu)->html()), 'The editor script carries the version of its file.');
    }

    public function testAnEntryLeftWithoutALabelShowsTheTitleOfItsTarget(): void
    {
        $menu = $this->createMenu('unlabelled', 'Unlabelled');
        $page = $this->givenAPage('Title of the page');

        $this->addEntry($menu, ['targetType' => 'page', 'pageId' => (string) $page, 'label' => '   ']);

        self::assertSame(['Title of the page'], array_column($this->rows($menu), 'label'));
        self::assertSame('', (string) $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$this->rows($menu)[0]['id'])->filterXPath('//input[@name="cms_menu_item[label]"]')->attr('value'), 'Nothing is stored as a label.');
    }

    public function testAnEntryIsEditedInTheLanguageOfTheScreen(): void
    {
        [$first, $other] = $this->twoLocales();
        $menu = $this->createMenu('edited', 'Edited');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/one', 'label' => 'Un'], $first);
        $entry = $this->rows($menu, $first)[0]['id'];

        $this->submitItemForm(self::LIST.'/'.$menu.'/entries/'.$entry.'?edit_locale='.$other, ['label' => 'One', 'url' => '/uno']);
        self::assertSame(302, $this->lastStatus());
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        self::assertSame('One', $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry.'?edit_locale='.$other)->filterXPath('//input[@name="cms_menu_item[label]"]')->attr('value'));
        self::assertSame('Un', $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry.'?edit_locale='.$first)->filterXPath('//input[@name="cms_menu_item[label]"]')->attr('value'), 'The label of the other language is kept.');
        self::assertSame('/uno', $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry.'?edit_locale='.$first)->filterXPath('//input[@name="cms_menu_item[url]"]')->attr('value'), 'The address is the entry\'s, whatever the language.');
    }

    public function testAnEntryIsNestedThreeLevelsDeepAndAFourthIsRefused(): void
    {
        $menu = $this->createMenu('depth', 'Depth');
        $ids = [];

        foreach (['One', 'Two', 'Three', 'Four'] as $label) {
            $this->addEntry($menu, ['targetType' => 'url', 'url' => '/'.strtolower($label), 'label' => $label]);
        }

        foreach ($this->rows($menu) as $row) {
            $ids[$row['label']] = $row['id'];
        }

        self::assertSame(200, $this->place($menu, $ids['Two'], $ids['One']));
        self::assertSame(200, $this->place($menu, $ids['Three'], $ids['Two']));
        self::assertSame([1, 2, 3, 1], array_column($this->rows($menu), 'depth'));

        $offered = array_keys($this->parentChoicesOf($menu, 'new'));
        self::assertNotContains('— — Three', $offered, 'A new entry is not offered a place under the third level.');
        self::assertContains('— Two', $offered);
        self::assertSame(409, $this->place($menu, $ids['Four'], $ids['Three']), 'A fourth level is refused.');
        self::assertNotSame('', $this->lastBody());
        self::assertSame([1, 2, 3, 1], array_column($this->rows($menu), 'depth'), 'Nothing moved.');
        self::assertNotContains($ids['Three'], array_map('intval', array_values($this->parentChoicesOf($menu, $ids['One']))), 'An entry is not offered a place under what is under it.');

        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/five', 'label' => 'Five', 'parent' => (string) $ids['Three']]);
        self::assertSame(200, $this->lastStatus(), 'The form is shown again: a fourth level is not among the places it offers.');
        self::assertCount(4, $this->rows($menu), 'The form refuses a fourth level too.');
    }

    public function testAnEntryIsMovedUpAndDownAmongItsSiblings(): void
    {
        $menu = $this->createMenu('moves', 'Moves');

        foreach (['A', 'B', 'C'] as $label) {
            $this->addEntry($menu, ['targetType' => 'url', 'url' => '/'.$label, 'label' => $label]);
        }

        $ids = array_column($this->rows($menu), 'id', 'label');
        $token = $this->tokenOf(self::LIST.'/'.$menu);

        self::assertSame(302, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$ids['C'].'/move/up', ['_token' => $token]));
        self::assertSame(['A', 'C', 'B'], array_column($this->rows($menu), 'label'));
        self::assertSame(302, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$ids['A'].'/move/down', ['_token' => $token]));
        self::assertSame(['C', 'A', 'B'], array_column($this->rows($menu), 'label'));
        self::assertSame(404, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$ids['A'].'/move/sideways', ['_token' => $token]));
    }

    public function testADraggedEntryIsPlacedAtAPositionUnderAnother(): void
    {
        $menu = $this->createMenu('places', 'Places');

        foreach (['A', 'B', 'C'] as $label) {
            $this->addEntry($menu, ['targetType' => 'url', 'url' => '/'.$label, 'label' => $label]);
        }

        $ids = array_column($this->rows($menu), 'id', 'label');

        self::assertSame(200, $this->place($menu, $ids['C'], 0, 1));
        self::assertSame(['C', 'A', 'B'], array_column($this->rows($menu), 'label'));
        self::assertSame(200, $this->place($menu, $ids['A'], $ids['B']));
        self::assertSame([['C', 1], ['B', 1], ['A', 2]], array_map(static fn (array $row): array => [$row['label'], $row['depth']], $this->rows($menu)));
    }

    public function testAnEntryHiddenHidesWhatIsUnderIt(): void
    {
        $menu = $this->createMenu('hidden', 'Hidden');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/parent', 'label' => 'Parent', 'visible' => null]);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/child', 'label' => 'Child']);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/shown', 'label' => 'Shown']);
        $ids = array_column($this->rows($menu), 'id', 'label');
        $this->place($menu, $ids['Child'], $ids['Parent']);

        $rows = array_column($this->rows($menu), null, 'label');
        self::assertTrue($rows['Parent']['hidden']);
        self::assertTrue($rows['Child']['hidden'], 'What is under a hidden entry is hidden with it.');
        self::assertFalse($rows['Shown']['hidden']);
        self::assertSame(1, $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//*[@data-testid="cms-menu-entry-'.$ids['Child'].'-hidden"]')->count());
    }

    public function testAnEntryIsDeletedWithWhatIsNestedUnderIt(): void
    {
        $menu = $this->createMenu('deletes', 'Deletes');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/a', 'label' => 'A']);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/b', 'label' => 'B']);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/c', 'label' => 'C']);
        $ids = array_column($this->rows($menu), 'id', 'label');
        $this->place($menu, $ids['B'], $ids['A']);

        self::assertSame(302, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$ids['A'].'/delete', ['_token' => $this->tokenOf(self::LIST.'/'.$menu)]));
        self::assertSame(['C'], array_column($this->rows($menu), 'label'));
        self::assertSame(404, $this->sendRequest('GET', self::LIST.'/'.$menu.'/entries/'.$ids['B']), 'What was nested went with it.');
    }

    public function testAPageInTheBinAndANumberNothingHasAreRefusedWithTheirReasons(): void
    {
        $menu = $this->createMenu('refused', 'Refused');
        $binned = $this->givenAPage('Binned page', binned: true);

        $this->addEntry($menu, ['targetType' => 'page', 'pageId' => (string) $binned, 'label' => 'Binned']);
        self::assertSame(200, $this->lastStatus());
        self::assertStringContainsString('This page is in the bin', $this->lastScreen()->text());

        $this->addEntry($menu, ['targetType' => 'page', 'pageId' => '999999', 'label' => 'Unknown']);
        self::assertSame(200, $this->lastStatus());
        self::assertStringContainsString('Nothing has this number any more', $this->lastScreen()->text());

        $this->addEntry($menu, ['targetType' => 'none', 'label' => '']);
        self::assertSame(200, $this->lastStatus());
        self::assertStringContainsString('needs a label', $this->lastScreen()->text());

        $this->addEntry($menu, ['targetType' => 'url', 'url' => '']);
        self::assertSame(200, $this->lastStatus());

        self::assertSame([], $this->rows($menu), 'Nothing was stored.');
    }

    public function testALanguageIsGivenAMenuOfItsOwnRealignedOnAnotherAndSentBack(): void
    {
        [$first, $other] = $this->twoLocales();
        $shared = $this->createMenu('locales', 'Locales', $first);
        $this->addEntry($shared, ['targetType' => 'url', 'url' => '/a', 'label' => 'A'], $first);
        $this->addEntry($shared, ['targetType' => 'url', 'url' => '/b', 'label' => 'B'], $first);

        $screen = $this->openScreen(self::LIST.'/'.$shared.'?edit_locale='.$other);
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-menu-status-shared"]')->count());
        $detach = $screen->filterXPath('//button[@data-testid="cms-menu-detach"]/ancestor::form');
        self::assertSame(302, $this->sendRequest('POST', (string) $detach->attr('action'), ['_token' => (string) $detach->filterXPath('.//input[@name="_token"]')->attr('value')]));
        preg_match('#/admin/cms/menus/(\d+)\?#', $this->lastLocation(), $found);
        $own = (int) ($found[1] ?? 0);
        self::assertNotSame(0, $own);
        self::assertNotSame($shared, $own);
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        $list = $this->openScreen(self::LIST.'?edit_locale='.$first);
        self::assertSame([$shared], $this->menuIds($list), 'The menu of a language has no row of its own.');
        self::assertSame(1, $list->filterXPath('//*[@data-testid="cms-menu-locale-'.$shared.'-'.$other.'"]')->count(), 'The language shows as having a menu of its own.');
        self::assertSame(strtoupper(substr($other, 0, 2)), trim($list->filterXPath('//*[@data-testid="cms-menu-locale-'.$shared.'-'.$other.'"]')->text()), 'The badge names the language by its code.');
        self::assertSame(1, $this->openScreen(self::LIST.'/'.$own.'?edit_locale='.$other)->filterXPath('//*[@data-testid="cms-menu-status-detached"]')->count());
        self::assertCount(2, $this->rows($own, $other), 'A copy of the shared menu.');

        // A GET on another row of the code goes to the row of the language edited.
        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/'.$shared.'?edit_locale='.$other));
        self::assertStringContainsString('/admin/cms/menus/'.$own.'?edit_locale='.$other, $this->lastLocation());

        // A GET on an entry screen of the shared row goes to the row of the language too.
        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/'.$shared.'/entries/new?edit_locale='.$other));
        self::assertStringContainsString('/admin/cms/menus/'.$own.'?edit_locale='.$other, $this->lastLocation());
        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/'.$shared.'/reattach?edit_locale='.$other), 'The shared menu is not sent back to itself.');
        self::assertStringContainsString('/admin/cms/menus/'.$shared.'?edit_locale='.$other, $this->lastLocation());

        // The menu of a language is not deleted from the list, and is not realigned on itself.
        self::assertSame(404, $this->sendRequest('POST', self::LIST.'/'.$own.'/delete', ['_token' => $this->tokenOf(self::LIST.'/'.$own.'?edit_locale='.$other)]));
        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/'.$own.'/realign?source='.$other.'&edit_locale='.$other));
        self::assertStringContainsString('/admin/cms/menus/'.$own.'?edit_locale='.$other, $this->lastLocation());

        // Realign it on the shared menu, after asking.
        $this->addEntry($shared, ['targetType' => 'url', 'url' => '/c', 'label' => 'C'], $first);
        $confirm = $this->openScreen(self::LIST.'/'.$own.'/realign?source=shared&edit_locale='.$other);
        self::assertSame(1, $confirm->filterXPath('//*[@data-testid="cms-menu-confirm-summary"]')->count());
        self::assertCount(2, $this->rows($own, $other), 'Asking changes nothing.');
        $form = $confirm->filterXPath('//button[@data-testid="cms-menu-confirm"]/ancestor::form');
        self::assertSame(403, $this->sendRequest('POST', (string) $form->attr('action'), ['source' => 'shared']), 'Without the token.');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value')]), 'A write without a source goes back to the screen.');
        self::assertCount(2, $this->rows($own, $other), 'and replaces nothing.');
        $posted = $confirm->filterXPath('//button[@data-testid="cms-menu-confirm"]/ancestor::form')->form()->getPhpValues();
        self::assertSame('shared', $posted['source'] ?? null, 'The confirmation sends the menu it copies from.');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), $posted));
        self::assertCount(3, $this->rows($own, $other));
        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/'.$own.'/realign?source=', []), 'A source nobody named goes back to the screen.');

        // Back to the shared menu, after asking.
        $confirm = $this->openScreen(self::LIST.'/'.$own.'/reattach?edit_locale='.$other);
        $form = $confirm->filterXPath('//button[@data-testid="cms-menu-confirm"]/ancestor::form');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value')]));
        self::assertStringContainsString('/admin/cms/menus/'.$shared.'?edit_locale='.$other, $this->lastLocation());
        self::assertSame(0, $this->openScreen(self::LIST.'?edit_locale='.$first)->filterXPath('//*[@data-testid="cms-menu-locale-'.$shared.'-'.$other.'"]')->count());
        self::assertSame(404, $this->sendRequest('GET', self::LIST.'/'.$own), 'The menu of the language is gone.');
        self::assertCount(3, $this->rows($shared, $first), 'The shared menu is untouched.');
    }

    public function testAMenuIsDeletedFromTheListWithItsEntries(): void
    {
        $keep = $this->createMenu('kept', 'Kept');
        $gone = $this->createMenu('gone', 'Gone');
        $this->addEntry($gone, ['targetType' => 'url', 'url' => '/a', 'label' => 'A']);

        $form = $this->openScreen(self::LIST)->filterXPath('//*[@data-testid="cms-menu-row-'.$gone.'"]//form[contains(@action, "/delete")]');
        self::assertStringContainsString('Delete this menu and all of its entries?', str_replace(['\\u0020', '\\u003F'], [' ', '?'], html_entity_decode((string) $form->attr('onsubmit'))), 'The screen asks first.');
        self::assertSame(302, $this->sendRequest('POST', self::LIST.'/'.$gone.'/delete?edit_locale='.$this->twoLocales()[1], ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value')]));
        self::assertStringContainsString('edit_locale='.$this->twoLocales()[1], $this->lastLocation(), 'Back to the list in the language edited.');

        self::assertSame([$keep], $this->menuIds($this->openScreen(self::LIST)));
        self::assertSame(404, $this->sendRequest('GET', self::LIST.'/'.$gone));
    }

    public function testAnUnknownMenuOrEntryIsNotFoundOnEveryRoute(): void
    {
        $menu = $this->createMenu('known', 'Known');
        $token = $this->tokenOf(self::LIST.'/'.$menu);

        foreach ([
            ['GET', self::LIST.'/999999'],
            ['POST', self::LIST.'/999999'],
            ['POST', self::LIST.'/999999/delete'],
            ['GET', self::LIST.'/999999/entries/new'],
            ['POST', self::LIST.'/999999/entries/new'],
            ['POST', self::LIST.'/999999/entries/1/delete'],
            ['POST', self::LIST.'/999999/entries/1/move/up'],
            ['POST', self::LIST.'/999999/entries/1/place'],
            ['POST', self::LIST.'/999999/detach'],
            ['GET', self::LIST.'/999999/realign?source=shared'],
            ['GET', self::LIST.'/999999/reattach'],
            ['GET', self::LIST.'/'.$menu.'/entries/999999'],
            ['POST', self::LIST.'/'.$menu.'/entries/999999/delete'],
            ['POST', self::LIST.'/'.$menu.'/entries/999999/move/down'],
            ['POST', self::LIST.'/'.$menu.'/entries/999999/place'],
            ['GET', self::LIST.'/abc'],
        ] as [$method, $url]) {
            self::assertSame(404, $this->sendRequest($method, $url, 'POST' === $method ? ['_token' => $token, 'parent' => 0, 'position' => 1] : []), $method.' '.$url);
        }
    }

    public function testWhoMayOnlyLookAtTheMenusSeesThemAndChangesNothing(): void
    {
        $menu = $this->createMenu('looked', 'Looked at');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/a', 'label' => 'A']);
        $entry = $this->rows($menu)[0]['id'];
        // The form of an entry is not drawn for a viewer: it is taken from the screen of an editor and sent with the token of the viewer.
        $itemForm = $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//input[@name="cms_menu_item[label]"]/ancestor::form')->form();
        $this->signInAsViewerOfTheMenus();
        $token = $this->tokenOf(self::LIST.'/'.$menu);
        $menuForm = $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//input[@name="cms_menu[title]"]/ancestor::form')->form();
        $menuValues = $menuForm->getPhpValues();
        $menuValues['cms_menu']['title'] = 'Changed';
        $itemValues = $itemForm->getPhpValues();
        $itemValues['_token'] = $token;
        $itemValues['cms_menu_item']['targetType'] = 'url';
        $itemValues['cms_menu_item']['url'] = '/forged';
        $itemValues['cms_menu_item']['label'] = 'Forged';

        self::assertSame([$menu], $this->menuIds($this->openScreen(self::LIST)), 'Seeing is allowed.');
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/'.$menu));
        self::assertSame(0, $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//*[@data-testid="cms-menu-detach"]')->count(), 'No button for who cannot use it.');
        self::assertSame(403, $this->sendRequest('GET', self::LIST.'/new'), 'No new menu.');
        self::assertSame(403, $this->sendRequest('POST', (string) $menuForm->getUri(), $menuValues));
        self::assertSame(403, $this->sendRequest('POST', (string) $itemForm->getUri(), $itemValues));
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu.'/delete', ['_token' => $token]));
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$entry.'/delete', ['_token' => $token]));
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$entry.'/move/down', ['_token' => $token]));
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$entry.'/place', ['_token' => $token, 'parent' => 0, 'position' => 1]));
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu.'/detach', ['_token' => $token]));
        self::assertSame(403, $this->sendRequest('GET', self::LIST.'/'.$menu.'/realign?source=shared'));
        self::assertSame(403, $this->sendRequest('GET', self::LIST.'/'.$menu.'/reattach'));
        self::assertSame(['A'], array_column($this->rows($menu), 'label'));
        self::assertStringContainsString('Looked at', $this->openScreen(self::LIST)->text());
    }

    public function testWhoMayOnlyLookAtTheMenusSeesNoButtonToWrite(): void
    {
        $menu = $this->createMenu('seen-only', 'Seen only');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/a', 'label' => 'A']);
        $entry = $this->rows($menu)[0]['id'];
        $write = [
            'the list has a button for a new menu' => ['list', '//a[contains(@href, "/admin/cms/menus/new")]'],
            'a row has a button to delete' => ['list', '//form[contains(@action, "/admin/cms/menus/'.$menu.'/delete")]'],
            'an entry has arrows to move' => ['edit', '//form[contains(@action, "/entries/'.$entry.'/move/")]'],
            'an entry has a link to edit' => ['edit', '//a[contains(@href, "/entries/'.$entry.'")]'],
            'an entry has a button to delete' => ['edit', '//form[contains(@action, "/entries/'.$entry.'/delete")]'],
            'the screen has a form to add an entry' => ['edit', '//*[@data-testid="cms-menu-entry-submit"]'],
            'the settings save' => ['edit', '//input[@name="cms_menu[title]"]/ancestor::form//button[@type="submit"]'],
        ];
        $screens = fn (): array => [
            'list' => $this->openScreen(self::LIST),
            'edit' => $this->openScreen(self::LIST.'/'.$menu),
        ];
        $asEditor = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertGreaterThan(0, $asEditor[$name]->filterXPath($xpath)->count(), 'An editor sees it: '.$what.'.');
        }

        $this->signInAsViewerOfTheMenus();
        $asViewer = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertSame(0, $asViewer[$name]->filterXPath($xpath)->count(), 'No such thing for a viewer: '.$what.'.');
        }

        self::assertSame(0, $asViewer['list']->filterXPath('//form[@method="post"]')->count());
        self::assertSame(0, $asViewer['edit']->filterXPath('//form[@method="post"]//button[@type="submit"]')->count());
    }

    public function testAWriteWithoutTheTokenOfTheScreensIsRefusedAndWritesNothing(): void
    {
        $menu = $this->createMenu('no-token', 'No token');
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/a', 'label' => 'A']);
        $entry = $this->rows($menu)[0]['id'];

        foreach ([
            self::LIST.'/'.$menu.'/delete',
            self::LIST.'/'.$menu.'/entries/'.$entry.'/delete',
            self::LIST.'/'.$menu.'/entries/'.$entry.'/move/down',
            self::LIST.'/'.$menu.'/entries/'.$entry.'/place',
            self::LIST.'/'.$menu.'/detach',
        ] as $url) {
            self::assertSame(403, $this->sendRequest('POST', $url), $url);
        }

        $values = $this->openScreen(self::LIST.'/'.$menu)->filterXPath('//input[@name="cms_menu[title]"]/ancestor::form')->form()->getPhpValues();
        $values['cms_menu']['title'] = 'Forged';
        unset($values['_token']);
        self::assertSame(403, $this->sendRequest('POST', self::LIST.'/'.$menu, $values));

        self::assertSame([$menu], $this->menuIds($this->openScreen(self::LIST)));
        self::assertSame(['A'], array_column($this->rows($menu), 'label'));
        self::assertStringContainsString('No token', $this->openScreen(self::LIST)->text());
    }

    public function testEveryLinkAndFormOfTheMenuScreensCarriesTheLocaleBeingEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $menu = $this->createMenu('links', 'Links', $first);
        $this->addEntry($menu, ['targetType' => 'url', 'url' => '/a', 'label' => 'A'], $first);
        $entry = $this->rows($menu, $first)[0]['id'];
        $this->openScreen(self::LIST.'?edit_locale='.$first);

        foreach ([self::LIST.'?edit_locale='.$other, self::LIST.'/new?edit_locale='.$other, self::LIST.'/'.$menu.'?edit_locale='.$other, self::LIST.'/'.$menu.'/entries/'.$entry.'?edit_locale='.$other] as $url) {
            $this->assertTheScreenCarriesTheLocale($this->openScreen($url), $other, $url);
        }

        self::assertSame(1, $this->openScreen(self::LIST.'/'.$menu.'?edit_locale='.$other)->filterXPath('//*[@data-testid="cms-language-switcher"]//a[@aria-current]|//*[@data-testid="bo-language-switcher"]')->count(), 'The switcher shows the language being edited.');

        // The screens of a language with a menu of its own: the realignment form and links, the two confirmations.
        $own = $this->detachFor($menu, $other);
        foreach ([self::LIST.'?edit_locale='.$other, self::LIST.'/'.$own.'?edit_locale='.$other, self::LIST.'/'.$own.'/realign?source=shared&edit_locale='.$other, self::LIST.'/'.$own.'/reattach?edit_locale='.$other] as $url) {
            $this->assertTheScreenCarriesTheLocale($this->openScreen($url), $other, $url);
        }

        $screen = $this->openScreen(self::LIST.'/'.$own.'?edit_locale='.$other);
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-menu-realign-shared"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-menu-realign"]')->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-menu-reattach"]')->count());
    }

    public function testTheListNamesAnEmptyMenuListInTheLanguageEdited(): void
    {
        [, $other] = $this->twoLocales();

        $list = $this->openScreen(self::LIST.'?edit_locale='.$other);

        self::assertNotSame([], $list->filterXPath('//main//a[contains(@href, "/menus/new")]')->each(static fn (Crawler $link): string => (string) $link->attr('href')));
        $this->assertTheScreenCarriesTheLocale($list, $other, self::LIST.'?edit_locale='.$other);
    }

    public function testThePageOfAnEntryIsSearchedInTheLanguageBeingEdited(): void
    {
        [, $other] = $this->twoLocales();
        $menu = $this->createMenu('picked', 'Picked');

        $picker = (string) $this->openScreen(self::LIST.'/'.$menu.'?edit_locale='.$other)->filterXPath('//input[@name="cms_menu_item[pageId]"]')->attr('data-cms-picker');

        parse_str((string) parse_url($picker, \PHP_URL_QUERY), $query);
        self::assertSame($other, $query['locale'] ?? null);
    }

    /** The menu a language is given by the button of the screen of the shared menu. */
    private function detachFor(int $shared, string $locale): int
    {
        $detach = $this->openScreen(self::LIST.'/'.$shared.'?edit_locale='.$locale)->filterXPath('//button[@data-testid="cms-menu-detach"]/ancestor::form');
        self::assertSame(302, $this->sendRequest('POST', (string) $detach->attr('action'), ['_token' => (string) $detach->filterXPath('.//input[@name="_token"]')->attr('value')]));
        self::assertSame(1, preg_match('#/admin/cms/menus/(\d+)\?#', $this->lastLocation(), $found));

        return (int) $found[1];
    }

    private function assertTheScreenCarriesTheLocale(Crawler $screen, string $other, string $url): void
    {
        $addresses = array_merge(
            $screen->filterXPath('//main//a[@href][not(ancestor::*[contains(@data-testid, "language-switcher")])]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
            // A form that reads (the realignment asks which menu to copy from) carries the language in a field.
            $screen->filterXPath('//main//form[@action][not(translate(@method, "GET", "get")="get")]')->each(static fn (Crawler $form): string => (string) $form->attr('action')),
            $screen->filterXPath('//main//*[@data-place-url]')->each(static fn (Crawler $node): string => (string) $node->attr('data-place-url')),
        );
        $own = array_values(array_filter($addresses, static fn (string $address): bool => str_contains($address, '/admin/cms/menus')));
        self::assertNotSame([], $own, $url);

        foreach ($own as $address) {
            self::assertStringContainsString('edit_locale='.$other, $address, $url);
            self::assertStringNotContainsString('edit_language_id', $address, $url);
        }

        self::assertSame(0, $screen->filterXPath('//*[not(ancestor-or-self::*[contains(@data-testid, "language-switcher")])][contains(@href, "edit_language_id") or contains(@action, "edit_language_id") or @name="edit_language_id"]')->count(), $url);

        foreach ($screen->filterXPath('//main//form[translate(@method, "GET", "get")="get"][contains(@action, "/menus/")]')->each(static fn (Crawler $form): int => $form->filterXPath('.//input[@name="edit_locale"]')->count()) as $fields) {
            self::assertSame(1, $fields, 'A form that reads keeps the language in a field: '.$url);
        }

        foreach ($screen->filterXPath('//main//input[@name="edit_locale"]')->each(static fn (Crawler $field): string => (string) $field->attr('value')) as $value) {
            self::assertSame($other, $value, 'A hidden field keeps the language: '.$url);
        }
    }

    /** @return list<int> */
    private function menuIds(Crawler $list): array
    {
        return array_map(
            static fn (string $testId): int => (int) substr($testId, \strlen('cms-menu-row-')),
            $list->filterXPath('//*[starts-with(@data-testid, "cms-menu-row-")]')->each(static fn (Crawler $row): string => (string) $row->attr('data-testid')),
        );
    }

    /**
     * The entries of the screen in the order it draws them.
     *
     * @return list<array{id: int, depth: int, label: string, hidden: bool}>
     */
    private function rows(int $menu, ?string $locale = null): array
    {
        $screen = $this->openScreen(self::LIST.'/'.$menu.(null === $locale ? '' : '?edit_locale='.$locale));

        return $screen->filterXPath('//tr[@data-row-id]')->each(static fn (Crawler $row): array => [
            'id' => (int) $row->attr('data-row-id'),
            'depth' => (int) $row->attr('data-depth'),
            'label' => trim($row->filterXPath('.//span[contains(@class, "fw-medium")]')->text()),
            'hidden' => null !== $row->attr('data-hidden'),
        ]);
    }

    private function menuEntryCount(int $menu): int
    {
        return (int) trim($this->openScreen(self::LIST)->filterXPath('//*[@data-testid="cms-menu-entries-'.$menu.'"]')->text());
    }

    /** @return array<string, int> */
    private function parentChoicesOf(int $menu, int|string $entry): array
    {
        $options = $this->openScreen(self::LIST.'/'.$menu.'/entries/'.$entry)->filterXPath('//select[@name="cms_menu_item[parent]"]/option');

        return array_combine(
            $options->each(static fn (Crawler $option): string => trim($option->text())),
            $options->each(static fn (Crawler $option): int => (int) $option->attr('value')),
        );
    }

    private function createMenu(string $code, string $title, ?string $locale = null): int
    {
        $this->submitMenuForm(self::LIST.'/new'.(null === $locale ? '' : '?edit_locale='.$locale), ['code' => $code, 'title' => $title]);
        self::assertSame(302, $this->lastStatus(), 'The menu was refused: '.substr(trim((string) preg_replace('/\s+/', ' ', strip_tags($this->lastBody()))), 0, 300));
        self::assertSame(1, preg_match('#/admin/cms/menus/(\d+)\?#', $this->lastLocation(), $found), $this->lastLocation());

        return (int) $found[1];
    }

    /**
     * @param array<string, string|null> $values a null removes the field (an unticked box)
     */
    private function submitMenuForm(string $url, array $values): void
    {
        $this->submitForm($url, 'cms_menu', $values);
    }

    /**
     * @param array<string, string|null> $values
     */
    private function submitItemForm(string $url, array $values): void
    {
        $this->submitForm($url, 'cms_menu_item', $values);
    }

    /**
     * @param array<string, string|null> $values
     */
    private function addEntry(int $menu, array $values, ?string $locale = null): void
    {
        $this->submitItemForm(self::LIST.'/'.$menu.'/entries/new'.(null === $locale ? '' : '?edit_locale='.$locale), $values);
    }

    /**
     * @param array<string, string|null> $values
     */
    private function submitForm(string $url, string $name, array $values): void
    {
        $form = $this->openScreen($url)->filterXPath('//input[@name="'.$name.'[code]" or @name="'.$name.'[label]"]/ancestor::form');
        self::assertGreaterThan(0, $form->count(), 'No form '.$name.' on '.$url);
        $form = $form->first()->form();
        $posted = $form->getPhpValues();

        foreach ($values as $field => $value) {
            if (null === $value) {
                unset($posted[$name][$field]);
            } else {
                $posted[$name][$field] = $value;
            }
        }

        $this->sendRequest('POST', $form->getUri(), $posted);
    }

    private function place(int $menu, int $entry, int $parent, int $position = 1): int
    {
        return $this->sendRequest('POST', self::LIST.'/'.$menu.'/entries/'.$entry.'/place', ['_token' => $this->tokenOf(self::LIST.'/'.$menu), 'parent' => $parent, 'position' => $position]);
    }

    private function tokenOf(string $url): string
    {
        $token = $this->openScreen($url)->filterXPath('//input[@name="_token"]')->first()->attr('value');
        self::assertNotNull($token);

        return $token;
    }
}
