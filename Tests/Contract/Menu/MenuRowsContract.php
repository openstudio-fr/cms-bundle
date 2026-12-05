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

namespace OpenStudio\CmsBundle\Tests\Contract\Menu;

use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuLocaleTakenException;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenu;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;

/**
 * The contract of the storage of the menus, written once and run with each
 * adapter: one menu per code and language, texts per language with no fallback,
 * the entries and the texts that go with their menu, a target stored as given,
 * dates from the clock of the core, to the second, in the time zone of PHP.
 *
 * After a refusal (MenuLocaleTakenException) a case only reads: on Thelia the
 * test runs inside a transaction that the failed write has marked.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait MenuRowsContract
{
    abstract protected function menuRows(): MenuRows;

    /**
     * `created_at` and `updated_at` of the menu, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedMenuDates(int $menuId): array;

    /**
     * `created_at` and `updated_at` of the entry, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedEntryDates(int $entryId): array;

    /** The rows of title of the menu, whatever their language. */
    abstract protected function storedTitleRows(int $menuId): int;

    /** The rows of label of the entry, whatever their language. */
    abstract protected function storedLabelRows(int $entryId): int;

    /** The last number aCode() gave. */
    private int $lastCode = 0;

    public function testAMenuReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $titles = ['fr_FR' => 'Menu principal', 'en_US' => 'Main menu', 'de_DE' => null];
        $id = $this->menuRows()->addMenu($code, '', false, $titles);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new StoredMenu($id, $code, '', false, ['de_DE' => null, 'en_US' => 'Main menu', 'fr_FR' => 'Menu principal'], $now, $now), $this->menuRows()->menu($id));
        self::assertSame(['de_DE' => null, 'en_US' => 'Main menu', 'fr_FR' => 'Menu principal'], $this->menuRows()->menu($id)?->titles, 'A title written as null reads as null, not as empty.');
    }

    public function testAnUnknownMenuIsNotFound(): void
    {
        $id = $this->menuRows()->addMenu($this->aCode(), '', true);

        self::assertNull($this->menuRows()->menu($id + 1000));
        self::assertNull($this->menuRows()->menuOf('no-such-menu', ''));
    }

    public function testAMenuIsVisibleOrNotAndSharedOrNot(): void
    {
        $shared = $this->menuRows()->addMenu($this->aCode(), '', true);
        $detached = $this->menuRows()->addMenu($this->aCode(), 'fr_FR', false);

        $sharedMenu = $this->menuRows()->menu($shared);
        $detachedMenu = $this->menuRows()->menu($detached);
        self::assertNotNull($sharedMenu);
        self::assertNotNull($detachedMenu);
        self::assertTrue($sharedMenu->visible);
        self::assertTrue($sharedMenu->isShared());
        self::assertFalse($detachedMenu->visible);
        self::assertFalse($detachedMenu->isShared());
    }

    public function testAMenuIsFoundByItsCodeAndItsLanguageExactlyWithNoFallback(): void
    {
        $code = $this->aCode();
        $shared = $this->menuRows()->addMenu($code, '', true);
        $french = $this->menuRows()->addMenu($code, 'fr_FR', true);

        self::assertSame($shared, $this->menuRows()->menuOf($code, '')?->id);
        self::assertSame($french, $this->menuRows()->menuOf($code, 'fr_FR')?->id);
        self::assertNull($this->menuRows()->menuOf($code, 'de_DE'));
        self::assertNull($this->menuRows()->menuOf($code.'-other', ''));
    }

    public function testTheMenuServedIsTheOneDetachedForTheLanguageElseTheSharedOne(): void
    {
        $code = $this->aCode();
        $shared = $this->menuRows()->addMenu($code, '', true);
        $french = $this->menuRows()->addMenu($code, 'fr_FR', true);
        $alone = $this->aCode();
        $this->menuRows()->addMenu($alone, 'fr_FR', true);

        self::assertSame($french, $this->menuRows()->servedMenu($code, 'fr_FR')?->id);
        self::assertSame($shared, $this->menuRows()->servedMenu($code, 'en_US')?->id);
        self::assertSame($shared, $this->menuRows()->servedMenu($code, '')?->id);
        self::assertNotNull($this->menuRows()->servedMenu($alone, 'fr_FR'));
        self::assertNull($this->menuRows()->servedMenu($alone, 'en_US'), 'A detached menu alone is read by its language alone.');
        self::assertNull($this->menuRows()->servedMenu('no-such-menu', 'fr_FR'));
    }

    public function testTheSharedMenusComeByCodeAndLeaveTheDetachedOnes(): void
    {
        $prefix = $this->aCode();
        $this->menuRows()->addMenu($prefix.'-zebra', '', true);
        $this->menuRows()->addMenu($prefix.'-apple', '', true);
        $this->menuRows()->addMenu($prefix.'-apple', 'fr_FR', true);
        $this->menuRows()->addMenu($prefix.'-mango', '', true);

        $codes = array_map(static fn (StoredMenu $menu): string => $menu->code, $this->menuRows()->sharedMenus());

        self::assertSame([$prefix.'-apple', $prefix.'-mango', $prefix.'-zebra'], array_values(array_filter($codes, static fn (string $code): bool => str_starts_with($code, $prefix))));
        self::assertSame($codes, array_values(array_unique($codes)));
    }

    public function testTheSharedMenusCarryTheirTitles(): void
    {
        $code = $this->aCode();
        $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Titre', 'en_US' => 'Title']);

        $found = array_values(array_filter($this->menuRows()->sharedMenus(), static fn (StoredMenu $menu): bool => $menu->code === $code));

        self::assertCount(1, $found);
        self::assertSame('Titre', $found[0]->titleIn('fr_FR'));
        self::assertSame('Title', $found[0]->titleIn('en_US'));
    }

    public function testTheDetachedLocalesOfACodeComeInTheOrderOfTheLocales(): void
    {
        $code = $this->aCode();
        $this->menuRows()->addMenu($code, '', true);
        $this->menuRows()->addMenu($code, 'fr_FR', true);
        $this->menuRows()->addMenu($code, 'de_DE', true);
        $this->menuRows()->addMenu($code, 'en_US', true);
        $this->menuRows()->addMenu($this->aCode(), 'es_ES', true);

        self::assertSame(['de_DE', 'en_US', 'fr_FR'], $this->menuRows()->detachedLocales($code));
        self::assertSame([], $this->menuRows()->detachedLocales('no-such-menu'));
    }

    public function testACodeIsTakenByAMenuOfAnyLanguage(): void
    {
        $shared = $this->aCode();
        $detached = $this->aCode();
        $this->menuRows()->addMenu($shared, '', true);
        $this->menuRows()->addMenu($detached, 'fr_FR', true);

        self::assertTrue($this->menuRows()->codeTaken($shared));
        self::assertTrue($this->menuRows()->codeTaken($detached));
        self::assertFalse($this->menuRows()->codeTaken($this->aCode()));
    }

    public function testATitleIsReadInItsLanguageWithNoFallback(): void
    {
        $id = $this->menuRows()->addMenu($this->aCode(), '', true, ['fr_FR' => 'Titre']);
        $menu = $this->menuRows()->menu($id);

        self::assertNotNull($menu);
        self::assertSame('Titre', $menu->titleIn('fr_FR'));
        self::assertNull($menu->titleIn('en_US'));
    }

    public function testACodeHoldsOneMenuPerLanguageAndTheSecondOneIsRefused(): void
    {
        $code = $this->aCode();
        $shared = $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Premier']);
        $french = $this->menuRows()->addMenu($code, 'fr_FR', true);
        $this->menuRows()->addMenu($code, 'de_DE', true);

        try {
            $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Second']);
            self::fail('A second shared menu was added.');
        } catch (MenuLocaleTakenException) {
        }

        try {
            $this->menuRows()->addMenu($code, 'fr_FR', true);
            self::fail('A second menu was added for a language.');
        } catch (MenuLocaleTakenException) {
        }

        self::assertSame('Premier', $this->menuRows()->menu($shared)?->titleIn('fr_FR'));
        self::assertSame($french, $this->menuRows()->menuOf($code, 'fr_FR')?->id);
        self::assertSame(['de_DE', 'fr_FR'], $this->menuRows()->detachedLocales($code));
    }

    public function testChangingAMenuWritesItsCodeItsVisibilityAndTheTitlesGivenAndKeepsTheOthers(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Ancien', 'en_US' => 'Old']);

        self::mockTime('2026-06-02 11:30:00');
        $renamed = $this->aCode();
        $this->menuRows()->changeMenu($id, $renamed, false, ['fr_FR' => 'Nouveau', 'de_DE' => 'Neu']);

        self::assertEquals(
            new StoredMenu($id, $renamed, '', false, ['de_DE' => 'Neu', 'en_US' => 'Old', 'fr_FR' => 'Nouveau'], new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->menuRows()->menu($id),
        );
    }

    public function testChangingATitleAloneStampsTheUpdateDateOfTheMenu(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Titre']);

        self::mockTime('2026-06-01 10:05:00');
        $this->menuRows()->changeMenu($id, $code, true, ['fr_FR' => 'Autre titre']);

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:05:00'], $this->storedMenuDates($id));
    }

    public function testChangingAMenuToTheCodeAnotherMenuHoldsInItsLanguageIsRefused(): void
    {
        $taken = $this->aCode();
        $own = $this->aCode();
        $this->menuRows()->addMenu($taken, '', true);
        $id = $this->menuRows()->addMenu($own, '', true, ['fr_FR' => 'Intact']);

        try {
            $this->menuRows()->changeMenu($id, $taken, false, ['fr_FR' => 'Changé']);
            self::fail('The code of another menu was given.');
        } catch (MenuLocaleTakenException) {
        }

        $menu = $this->menuRows()->menu($id);
        self::assertNotNull($menu);
        self::assertSame($own, $menu->code);
        self::assertTrue($menu->visible);
    }

    public function testChangingAnUnknownMenuStoresNothing(): void
    {
        $code = $this->aCode();
        $id = $this->menuRows()->addMenu($code, '', true);

        $this->menuRows()->changeMenu($id + 1000, $this->aCode(), false, ['fr_FR' => 'Orphelin']);

        self::assertNull($this->menuRows()->menu($id + 1000));
        self::assertSame(0, $this->storedTitleRows($id + 1000));
        self::assertSame($code, $this->menuRows()->menu($id)?->code);
    }

    public function testRenamingTheDetachedMenusLeavesTheSharedOneAndTheOtherCodes(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $old = $this->aCode();
        $other = $this->aCode();
        $new = $this->aCode();
        $shared = $this->menuRows()->addMenu($old, '', true, ['fr_FR' => 'Partagé']);
        $french = $this->menuRows()->addMenu($old, 'fr_FR', true, ['fr_FR' => 'Français']);
        $german = $this->menuRows()->addMenu($old, 'de_DE', true);
        $untouched = $this->menuRows()->addMenu($other, 'fr_FR', true);

        self::mockTime('2026-06-02 09:00:00');
        $this->menuRows()->renameDetached($old, $new);

        self::assertSame($old, $this->menuRows()->menu($shared)?->code);
        self::assertSame($new, $this->menuRows()->menu($french)?->code);
        self::assertSame($new, $this->menuRows()->menu($german)?->code);
        self::assertSame($other, $this->menuRows()->menu($untouched)?->code);
        self::assertSame(['de_DE', 'fr_FR'], $this->menuRows()->detachedLocales($new));
        self::assertSame([], $this->menuRows()->detachedLocales($old));
        self::assertSame('Français', $this->menuRows()->menu($french)?->titleIn('fr_FR'));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 09:00:00'], $this->storedMenuDates($french));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedMenuDates($shared));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedMenuDates($untouched));
    }

    public function testRenamingTheDetachedMenusToACodeTheirLanguageHoldsIsRefused(): void
    {
        $old = $this->aCode();
        $new = $this->aCode();
        $french = $this->menuRows()->addMenu($old, 'fr_FR', true);
        $this->menuRows()->addMenu($new, 'fr_FR', true);

        try {
            $this->menuRows()->renameDetached($old, $new);
            self::fail('The detached menu took a code its language holds.');
        } catch (MenuLocaleTakenException) {
        }

        self::assertSame($old, $this->menuRows()->menu($french)?->code);
    }

    public function testDeletingAMenuTakesItsTitlesItsEntriesAndTheirLabelsAndLeavesTheOthers(): void
    {
        $gone = $this->menuRows()->addMenu($this->aCode(), '', true, ['fr_FR' => 'Parti', 'en_US' => 'Gone']);
        $goneEntry = $this->anEntry($gone, labels: ['fr_FR' => 'Étiquette']);
        $kept = $this->menuRows()->addMenu($this->aCode(), '', true, ['fr_FR' => 'Gardé']);
        $keptEntry = $this->anEntry($kept, labels: ['fr_FR' => 'Gardée']);

        $this->menuRows()->deleteMenu($gone);
        $this->menuRows()->deleteMenu($gone + 1000);

        self::assertNull($this->menuRows()->menu($gone));
        self::assertSame(0, $this->storedTitleRows($gone));
        self::assertSame([], $this->menuRows()->entries($gone));
        self::assertSame(0, $this->storedLabelRows($goneEntry));
        self::assertSame('Gardé', $this->menuRows()->menu($kept)?->titleIn('fr_FR'));
        self::assertSame('Gardée', $this->menuRows()->entry($kept, $keptEntry)?->labelIn('fr_FR'));
    }

    public function testDeletingTheDetachedMenusKeepsTheSharedOneAndTheOtherCodes(): void
    {
        $code = $this->aCode();
        $shared = $this->menuRows()->addMenu($code, '', true);
        $sharedEntry = $this->anEntry($shared);
        $french = $this->menuRows()->addMenu($code, 'fr_FR', true, ['fr_FR' => 'Français']);
        $frenchEntry = $this->anEntry($french, labels: ['fr_FR' => 'Entrée']);
        $german = $this->menuRows()->addMenu($code, 'de_DE', true);
        $other = $this->menuRows()->addMenu($this->aCode(), 'fr_FR', true);

        $this->menuRows()->deleteDetached($code);

        self::assertNotNull($this->menuRows()->menu($shared));
        self::assertNotNull($this->menuRows()->entry($shared, $sharedEntry));
        self::assertNotNull($this->menuRows()->menu($other));
        self::assertNull($this->menuRows()->menu($french));
        self::assertNull($this->menuRows()->menu($german));
        self::assertSame([], $this->menuRows()->detachedLocales($code));
        self::assertSame(0, $this->storedTitleRows($french));
        self::assertSame([], $this->menuRows()->entries($french));
        self::assertSame(0, $this->storedLabelRows($frenchEntry));
    }

    public function testAnEntryReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $parent = $this->anEntry($menu);
        $values = new MenuEntryValues($parent, 4, 'url', null, 'https://example.com/?a=1&b=2', true, false);
        $id = $this->menuRows()->addEntry($menu, $values, ['fr_FR' => 'Lien', 'en_US' => 'Link', 'de_DE' => null]);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertSame(['de_DE' => null, 'en_US' => 'Link', 'fr_FR' => 'Lien'], $this->menuRows()->entry($menu, $id)?->labels, 'A label written as null reads as null, not as empty.');
        self::assertEquals(
            new StoredMenuEntry($id, $menu, $parent, 4, 'url', null, 'https://example.com/?a=1&b=2', true, false, ['de_DE' => null, 'en_US' => 'Link', 'fr_FR' => 'Lien'], $now, $now),
            $this->menuRows()->entry($menu, $id),
        );
    }

    public function testAnEntryTakesTheValuesOfAPlainOneWhenNothingIsSaid(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->menuRows()->addEntry($menu, new MenuEntryValues(0, 1, 'page', 12));
        $entry = $this->menuRows()->entry($menu, $id);

        self::assertSame(12, $entry?->targetId);
        self::assertNull($entry->url);
        self::assertFalse($entry->openNewTab);
        self::assertTrue($entry->visible);
        self::assertSame([], $entry->labels);
    }

    public function testAnUnknownEntryOrOneOfAnotherMenuIsNotFound(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $other = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu);

        self::assertNull($this->menuRows()->entry($menu, $id + 1000));
        self::assertNull($this->menuRows()->entry($other, $id));
        self::assertNotNull($this->menuRows()->entry($menu, $id));
    }

    public function testTheEntriesOfAMenuComeByPositionThenByIdAndLeaveTheOtherMenus(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $third = $this->anEntry($menu, position: 3);
        $firstA = $this->anEntry($menu, position: 1);
        $firstB = $this->anEntry($menu, position: 1);
        $second = $this->anEntry($menu, position: 2, parent: $third);
        $this->anEntry($this->menuRows()->addMenu($this->aCode(), '', true), position: 1);

        self::assertSame([$firstA, $firstB, $second, $third], array_map(static fn (StoredMenuEntry $entry): int => $entry->id, $this->menuRows()->entries($menu)));
        self::assertSame([], $this->menuRows()->entries($menu + 1000));
    }

    public function testTheTargetAndTheParentAreStoredAsGivenAndNeverChecked(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->menuRows()->addEntry($menu, new MenuEntryValues(987654, 1, 'something-else', 123456789));
        $entry = $this->menuRows()->entry($menu, $id);

        self::assertSame(987654, $entry?->parent);
        self::assertSame('something-else', $entry->targetType);
        self::assertSame(123456789, $entry->targetId);
    }

    public function testTheEntriesAreCountedPerMenu(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $this->anEntry($menu);
        $this->anEntry($menu);
        $other = $this->menuRows()->addMenu($this->aCode(), '', true);
        $this->anEntry($other);

        self::assertSame(2, $this->menuRows()->entryCount($menu));
        self::assertSame(1, $this->menuRows()->entryCount($other));
        self::assertSame(0, $this->menuRows()->entryCount($menu + 1000));
    }

    public function testATextOfAnEntryIsReadInItsLanguageWithNoFallback(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu, labels: ['fr_FR' => 'Accueil']);
        $entry = $this->menuRows()->entry($menu, $id);

        self::assertNotNull($entry);
        self::assertSame('Accueil', $entry->labelIn('fr_FR'));
        self::assertNull($entry->labelIn('en_US'));
    }

    public function testChangingAnEntryWritesEveryValueAgainAndKeepsItsLabelsAndItsCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->menuRows()->addEntry($menu, new MenuEntryValues(0, 1, 'page', 5), ['fr_FR' => 'Page']);

        self::mockTime('2026-06-02 12:00:00');
        $this->menuRows()->changeEntry($id, new MenuEntryValues(77, 9, 'url', null, 'https://example.com', true, false));

        self::assertEquals(
            new StoredMenuEntry($id, $menu, 77, 9, 'url', null, 'https://example.com', true, false, ['fr_FR' => 'Page'], new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 12:00:00')),
            $this->menuRows()->entry($menu, $id),
        );
    }

    public function testChangingAnUnknownEntryStoresNothing(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu);

        $this->menuRows()->changeEntry($id + 1000, new MenuEntryValues(0, 1, 'page', 1));

        self::assertNull($this->menuRows()->entry($menu, $id + 1000));
        self::assertSame(1, $this->menuRows()->entryCount($menu));
    }

    public function testLabellingWritesOneLanguageAndReplacesWhatWasWrittenInIt(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu, labels: ['fr_FR' => 'Ancien', 'en_US' => 'Old']);

        $this->menuRows()->labelEntry($id, 'fr_FR', 'Nouveau');
        $this->menuRows()->labelEntry($id, 'de_DE', 'Neu');
        $this->menuRows()->labelEntry($id, 'es_ES', null);

        self::assertSame(
            ['de_DE' => 'Neu', 'en_US' => 'Old', 'es_ES' => null, 'fr_FR' => 'Nouveau'],
            $this->menuRows()->entry($menu, $id)?->labels,
        );
    }

    public function testLabellingAnUnknownEntryStoresNoText(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu);

        $this->menuRows()->labelEntry($id + 1000, 'fr_FR', 'Orphelin');

        self::assertSame(0, $this->storedLabelRows($id + 1000));
        self::assertNull($this->menuRows()->entry($menu, $id + 1000));
    }

    public function testLabellingKeepsTheDatesOfTheEntry(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $id = $this->anEntry($menu);
        $before = $this->storedEntryDates($id);

        self::mockTime('2026-06-02 10:00:00');
        $this->menuRows()->labelEntry($id, 'fr_FR', 'Titre');

        self::assertSame($before, $this->storedEntryDates($id));
    }

    public function testFilingAnEntryUnderAnotherChangesItsParentAndKeepsItsPosition(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $parent = $this->anEntry($menu, position: 1);
        $id = $this->anEntry($menu, position: 7);

        self::mockTime('2026-06-02 10:00:00');
        $this->menuRows()->fileUnder($id, $parent);

        $entry = $this->menuRows()->entry($menu, $id);
        self::assertSame($parent, $entry?->parent);
        self::assertSame(7, $entry->position);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 10:00:00'], $this->storedEntryDates($id));

        $this->menuRows()->fileUnder($id, 0);
        $this->menuRows()->fileUnder($id + 1000, $parent);

        self::assertSame(0, $this->menuRows()->entry($menu, $id)?->parent);
        self::assertNull($this->menuRows()->entry($menu, $id + 1000));
    }

    public function testSettingPositionsMovesAndStampsOnlyTheEntriesWhosePositionChanges(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $stays = $this->anEntry($menu, position: 1);
        $moves = $this->anEntry($menu, position: 2);
        $added = $this->storedEntryDates($moves);

        self::mockTime('2026-06-02 11:30:00');
        $this->menuRows()->setPositions($menu, [$stays => 1, $moves => 5]);
        $this->menuRows()->setPositions($menu, []);

        self::assertSame(1, $this->menuRows()->entry($menu, $stays)?->position);
        self::assertSame(5, $this->menuRows()->entry($menu, $moves)?->position);
        self::assertSame($added, $this->storedEntryDates($stays));
        self::assertSame([$added[0], '2026-06-02 11:30:00'], $this->storedEntryDates($moves));
    }

    public function testSettingPositionsLeavesTheEntriesOfAnotherMenu(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $otherMenu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $foreign = $this->anEntry($otherMenu, position: 3);

        $this->menuRows()->setPositions($menu, [$foreign => 9]);

        self::assertSame(3, $this->menuRows()->entry($otherMenu, $foreign)?->position);
    }

    public function testDeletingEntriesTakesThemWithTheirLabelsAndLeavesTheOthersAndTheirChildren(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $gone = $this->anEntry($menu, position: 1, labels: ['fr_FR' => 'Parti']);
        $alsoGone = $this->anEntry($menu, position: 2);
        $child = $this->anEntry($menu, position: 3, parent: $gone);
        $kept = $this->anEntry($menu, position: 4, labels: ['fr_FR' => 'Gardé']);
        $otherMenu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $foreign = $this->anEntry($otherMenu);

        $this->menuRows()->deleteEntries($menu, [$gone, $alsoGone, $foreign, $kept + 1000]);
        $this->menuRows()->deleteEntries($menu, []);

        self::assertSame([$child, $kept], array_map(static fn (StoredMenuEntry $entry): int => $entry->id, $this->menuRows()->entries($menu)));
        self::assertSame($gone, $this->menuRows()->entry($menu, $child)?->parent, 'The children of an entry deleted are not touched.');
        self::assertSame(0, $this->storedLabelRows($gone));
        self::assertNotNull($this->menuRows()->entry($otherMenu, $foreign), 'An entry of another menu is not deleted.');
    }

    public function testClearingAMenuTakesEveryEntryAndOnlyThoseOfThatMenu(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true, ['fr_FR' => 'Reste']);
        $first = $this->anEntry($menu, labels: ['fr_FR' => 'Un']);
        $this->anEntry($menu);
        $other = $this->menuRows()->addMenu($this->aCode(), '', true);
        $kept = $this->anEntry($other);

        $this->menuRows()->clearEntries($menu);

        self::assertSame(0, $this->menuRows()->entryCount($menu));
        self::assertSame(0, $this->storedLabelRows($first));
        self::assertSame('Reste', $this->menuRows()->menu($menu)?->titleIn('fr_FR'));
        self::assertNotNull($this->menuRows()->entry($other, $kept));
    }

    public function testAnEntryOfAnyMenuLinksToItsTargetByTypeAndId(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $this->anEntry($menu, type: 'page', target: 424242);
        $this->anEntry($this->menuRows()->addMenu($this->aCode(), 'fr_FR', true), type: 'content', target: 535353);

        self::assertTrue($this->menuRows()->linksTo('page', [424242]));
        self::assertTrue($this->menuRows()->linksTo('page', [1, 424242]));
        self::assertTrue($this->menuRows()->linksTo('content', [535353]));
        self::assertFalse($this->menuRows()->linksTo('page', [535353]), 'The type counts.');
        self::assertFalse($this->menuRows()->linksTo('content', [424242]), 'The type counts.');
        self::assertFalse($this->menuRows()->linksTo('page', [111111]));
        self::assertFalse($this->menuRows()->linksTo('page', []));
    }

    public function testTheExistingIdsAreThoseOfAMenuSharedOrDetachedInAscendingOrder(): void
    {
        // The codes sort the other way round than the ids: a read that leaves the order to an index on the code shows it.
        $shared = $this->menuRows()->addMenu('z-'.$this->aCode(), '', true);
        $detached = $this->menuRows()->addMenu('a-'.$this->aCode(), 'fr_FR', false);
        $missing = max($shared, $detached) + 100000;

        self::assertSame([$shared, $detached], $this->menuRows()->existingIds([$detached, $missing, $shared]));
        self::assertSame([$detached], $this->menuRows()->existingIds([$missing, $detached]));
        self::assertSame([$shared], $this->menuRows()->existingIds([$shared, $shared]));
        self::assertSame([], $this->menuRows()->existingIds([$missing]));
        self::assertSame([], $this->menuRows()->existingIds([]));

        $this->menuRows()->deleteMenu($shared);

        self::assertSame([$detached], $this->menuRows()->existingIds([$shared, $detached]), 'A deleted menu is gone.');
    }

    public function testEveryMenuIsReadSharedOnesFirstThenByLanguageThenById(): void
    {
        // Added in the reverse of the order they must come in, the codes sorting the other way round than the ids.
        $fr = $this->menuRows()->addMenu('z-'.$this->aCode(), 'fr_FR', true, ['fr_FR' => 'Barre']);
        $en = $this->menuRows()->addMenu('y-'.$this->aCode(), 'en_US', true);
        $enSecond = $this->menuRows()->addMenu('a-'.$this->aCode(), 'en_US', true);
        $sharedSecond = $this->menuRows()->addMenu('b-'.$this->aCode(), '', false, ['en_US' => 'Second']);
        $shared = $this->menuRows()->addMenu('x-'.$this->aCode(), '', true);
        $own = [$fr, $en, $enSecond, $sharedSecond, $shared];

        $menus = array_values(array_filter($this->menuRows()->allMenus(), static fn (StoredMenu $menu): bool => \in_array($menu->id, $own, true)));

        self::assertSame([$sharedSecond, $shared, $en, $enSecond, $fr], array_map(static fn (StoredMenu $menu): int => $menu->id, $menus));
        self::assertSame(['en_US' => 'Second'], $menus[0]->titles);
        self::assertFalse($menus[0]->visible);
        self::assertSame(['fr_FR' => 'Barre'], $menus[4]->titles);
    }

    public function testNoIdsAsksAboutAnyTargetOfTheType(): void
    {
        $this->anEntry($this->menuRows()->addMenu($this->aCode(), '', true), type: 'sort-of-a-type', target: 1);

        self::assertTrue($this->menuRows()->linksTo('sort-of-a-type'));
        self::assertFalse($this->menuRows()->linksTo('another-sort-of-type'));
    }

    public function testDeletingTheEntriesPointingAtATargetLiftsTheirChildrenOntoTheirParent(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $other = $this->menuRows()->addMenu($this->aCode(), 'fr_FR', true);
        $top = $this->anEntry($menu, position: 1, type: 'url');
        $pointing = $this->anEntry($menu, position: 1, parent: $top, type: 'page', target: 616161, labels: ['fr_FR' => 'Cible']);
        $child = $this->anEntry($menu, position: 1, parent: $pointing, type: 'url');
        $grandChild = $this->anEntry($menu, position: 1, parent: $child, type: 'url');
        $inOther = $this->anEntry($other, position: 1, type: 'page', target: 616161);
        $otherTarget = $this->anEntry($menu, position: 2, type: 'page', target: 626262);
        $otherType = $this->anEntry($menu, position: 3, type: 'content', target: 616161);

        self::mockTime('2026-06-02 10:00:00');
        $deleted = $this->menuRows()->deleteEntriesPointingAt('page', 616161);

        self::assertSame(2, $deleted);
        self::assertNull($this->menuRows()->entry($menu, $pointing));
        self::assertNull($this->menuRows()->entry($other, $inOther));
        self::assertSame(0, $this->storedLabelRows($pointing));
        self::assertSame($top, $this->menuRows()->entry($menu, $child)?->parent, 'The child takes the place of the entry deleted.');
        self::assertSame($child, $this->menuRows()->entry($menu, $grandChild)?->parent);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 10:00:00'], $this->storedEntryDates($child));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedEntryDates($grandChild));
        self::assertNotNull($this->menuRows()->entry($menu, $otherTarget));
        self::assertNotNull($this->menuRows()->entry($menu, $otherType));
        self::assertSame(0, $this->menuRows()->deleteEntriesPointingAt('page', 616161));
    }

    public function testAnEntryPointingAtTheTargetAmongItsChildrenLiftsThemOverTheOnesDeletedBefore(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $first = $this->anEntry($menu, position: 1, type: 'page', target: 717171);
        $second = $this->anEntry($menu, position: 1, parent: $first, type: 'page', target: 717171);
        $third = $this->anEntry($menu, position: 1, parent: $second, type: 'url');

        self::assertSame(2, $this->menuRows()->deleteEntriesPointingAt('page', 717171));

        self::assertSame(0, $this->menuRows()->entry($menu, $third)?->parent, 'The parent read is the one after the first lift.');
    }

    public function testFourByteCharactersReadBackAsTheyWereWritten(): void
    {
        $code = $this->aCode();
        $menu = $this->menuRows()->addMenu($code, '', true, ['fr_FR' => 'Menu 📷']);
        $this->menuRows()->changeMenu($menu, $code, true, ['en_US' => 'Menu 𝄞']);
        $entry = $this->menuRows()->addEntry($menu, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/?q=😀'), ['fr_FR' => 'Lien 📷']);
        $this->menuRows()->labelEntry($entry, 'en_US', 'Link 🗺️');

        self::assertEquals(['en_US' => 'Menu 𝄞', 'fr_FR' => 'Menu 📷'], $this->menuRows()->menu($menu)?->titles);
        self::assertEquals(['en_US' => 'Link 🗺️', 'fr_FR' => 'Lien 📷'], $this->menuRows()->entry($menu, $entry)?->labels);
        self::assertSame('https://example.com/?q=😀', $this->menuRows()->entry($menu, $entry)?->url);
    }

    public function testAddingStampsBothDatesFromTheClockToTheSecondInTheZoneOfPhp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-14 14:09:26.535', new \DateTimeZone('UTC')));

        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);
        $entry = $this->anEntry($menu);
        $expected = (new \DateTimeImmutable('2026-03-14 14:09:26', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d H:i:s');

        self::assertSame([$expected, $expected], $this->storedMenuDates($menu));
        self::assertSame([$expected, $expected], $this->storedEntryDates($entry));
    }

    /**
     * @param array<string, ?string> $labels
     */
    private function anEntry(int $menu, int $position = 1, int $parent = 0, string $type = 'page', ?int $target = null, array $labels = []): int
    {
        return $this->menuRows()->addEntry($menu, new MenuEntryValues($parent, $position, $type, $target), $labels);
    }

    private function aCode(): string
    {
        return 'contract-'.++$this->lastCode.'-'.bin2hex(random_bytes(3));
    }
}
