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

namespace OpenStudio\CmsBundle\Tests\Contract\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;

/**
 * The contract of the storage of the page template of each catalogue item, written once and run with each adapter that
 * keeps some: one template per item, whatever the languages, the item named by its type and its id together, dates from
 * the clock of the core.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait ItemTemplateRowsContract
{
    abstract protected function templateRows(): ItemTemplateRows;

    /**
     * `created_at` and `updated_at` of the link, as the table holds them; null when the item has none.
     *
     * @return array{string, string}|null
     */
    abstract protected function storedLinkDates(string $itemType, int $itemId): ?array;

    public function testAnItemFollowsNoTemplateUntilItIsGivenOne(): void
    {
        self::assertNull($this->templateRows()->pageTypeOf('product', 900001));

        $this->templateRows()->assign('product', 900001, 'recipe');

        self::assertSame('recipe', $this->templateRows()->pageTypeOf('product', 900001));
    }

    public function testTheItemIsItsTypeAndItsIdTogether(): void
    {
        $this->templateRows()->assign('product', 900001, 'recipe');

        self::assertNull($this->templateRows()->pageTypeOf('category', 900001));
        self::assertNull($this->templateRows()->pageTypeOf('product', 900002));
    }

    public function testAnotherTemplateTakesThePlaceOfTheFirst(): void
    {
        $this->templateRows()->assign('product', 900001, 'recipe');
        $this->templateRows()->assign('product', 900001, 'landing');

        self::assertSame('landing', $this->templateRows()->pageTypeOf('product', 900001));
        self::assertEquals([new StoredItemTemplate('product', 900001, 'landing')], $this->ownLinks());
    }

    public function testEveryLinkComesByTypeThenId(): void
    {
        $this->templateRows()->assign('product', 900010, 'recipe');
        $this->templateRows()->assign('product', 900002, 'landing');
        $this->templateRows()->assign('category', 900011, 'recipe');

        self::assertEquals([
            new StoredItemTemplate('category', 900011, 'recipe'),
            new StoredItemTemplate('product', 900002, 'landing'),
            new StoredItemTemplate('product', 900010, 'recipe'),
        ], $this->ownLinks());
    }

    public function testTheItemsAreCountedByTemplateWhateverTheirType(): void
    {
        $this->templateRows()->assign('product', 900001, 'contract-recipe');
        $this->templateRows()->assign('category', 900001, 'contract-recipe');
        $this->templateRows()->assign('product', 900002, 'contract-landing');

        $counts = $this->templateRows()->countsByPageType();

        self::assertSame(2, $counts['contract-recipe'] ?? null);
        self::assertSame(1, $counts['contract-landing'] ?? null);
        self::assertArrayNotHasKey('contract-unused', $counts);
    }

    public function testAnItemForgottenLeavesTheOthers(): void
    {
        $this->templateRows()->assign('product', 900001, 'recipe');
        $this->templateRows()->assign('category', 900001, 'recipe');
        $this->templateRows()->assign('product', 900002, 'recipe');

        $this->templateRows()->removeOfItem('product', 900001);
        $this->templateRows()->removeOfItem('product', 900099);

        self::assertEquals([
            new StoredItemTemplate('category', 900001, 'recipe'),
            new StoredItemTemplate('product', 900002, 'recipe'),
        ], $this->ownLinks());
    }

    public function testTheDatesComeFromTheClockAndTheSameTemplateGivenAgainMovesNone(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $this->templateRows()->assign('product', 900001, 'recipe');

        self::mockTime('2026-06-02 11:30:00');
        $this->templateRows()->assign('product', 900001, 'recipe');

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedLinkDates('product', 900001));

        $this->templateRows()->assign('product', 900001, 'landing');

        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 11:30:00'], $this->storedLinkDates('product', 900001));
    }

    public function testAnItemHoldsNoValueUntilItsDraftIsGivenSome(): void
    {
        $rows = $this->templateRows();

        self::assertNull($rows->fieldsOf('product', 900001, 'fr_FR'), 'No template, no value to speak of.');

        $rows->assign('product', 900001, 'recipe');

        self::assertEquals(new StoredItemFields(), $rows->fieldsOf('product', 900001, 'fr_FR'));

        $rows->saveDraftFields('product', 900001, 'fr_FR', new WrittenFields('{"serves":4}', '{"tip":"Chaud"}'));

        self::assertEquals(new StoredItemFields('{"serves":4}', '{"tip":"Chaud"}'), $rows->fieldsOf('product', 900001, 'fr_FR'));
        self::assertEquals(new StoredItemFields('{"serves":4}'), $rows->fieldsOf('product', 900001, 'en_US'), 'The shared values are the ones of every language.');
        self::assertNull($rows->fieldsOf('category', 900001, 'fr_FR'));
    }

    public function testPublishingALanguagePutsOnlineItsValuesAndTheSharedOnes(): void
    {
        $rows = $this->templateRows();
        $rows->assign('product', 900001, 'recipe');
        $rows->saveDraftFields('product', 900001, 'fr_FR', new WrittenFields('{"serves":4}', '{"tip":"Chaud"}'));
        $rows->saveDraftFields('product', 900001, 'en_US', new WrittenFields('{"serves":4}', '{"tip":"Hot"}'));

        $rows->publishFields('product', 900001, 'fr_FR');
        $rows->saveDraftFields('product', 900001, 'fr_FR', new WrittenFields('{"serves":6}', null));

        self::assertEquals(new StoredItemFields('{"serves":6}', null, '{"serves":4}', '{"tip":"Chaud"}'), $rows->fieldsOf('product', 900001, 'fr_FR'), 'A draft saved since stays a draft.');
        self::assertEquals(new StoredItemFields('{"serves":6}', '{"tip":"Hot"}', '{"serves":4}', null), $rows->fieldsOf('product', 900001, 'en_US'));

        $rows->publishFields('product', 900001, 'fr_FR');

        self::assertEquals(new StoredItemFields('{"serves":6}', null, '{"serves":6}', null), $rows->fieldsOf('product', 900001, 'fr_FR'), 'A value emptied goes offline.');
    }

    public function testEveryValueIsWrittenAtOnceByAnImportAndTheLanguagesAreNamed(): void
    {
        $rows = $this->templateRows();
        $rows->assign('product', 900001, 'recipe');
        self::assertSame([], $rows->fieldLocales('product', 900001));

        $rows->overwriteFields('product', 900001, 'xx_XX', new StoredItemFields('{"serves":1}'));
        self::assertSame([], $rows->fieldLocales('product', 900001), 'No value of its own, no language.');

        $all = new StoredItemFields('{"serves":4}', '{"tip":"Chaud"}', '{"serves":2}', '{"tip":"Froid"}');
        $rows->overwriteFields('product', 900001, 'fr_FR', $all);
        $rows->overwriteFields('product', 900001, 'en_US', new StoredItemFields('{"serves":4}', null, '{"serves":2}', '{"tip":"Cold"}'));

        self::assertEquals($all, $rows->fieldsOf('product', 900001, 'fr_FR'));
        self::assertSame(['en_US', 'fr_FR'], $rows->fieldLocales('product', 900001));
    }

    public function testTheValuesStayUnderAnotherTemplateAndGoWithTheLink(): void
    {
        $rows = $this->templateRows();
        $rows->assign('product', 900001, 'recipe');
        $rows->assign('product', 900002, 'recipe');
        $values = new StoredItemFields('{"serves":4}', '{"tip":"Chaud"}', '{"serves":2}', '{"tip":"Froid"}');
        $rows->overwriteFields('product', 900001, 'fr_FR', $values);
        $rows->overwriteFields('product', 900002, 'fr_FR', $values);

        $rows->assign('product', 900001, 'landing');
        self::assertEquals($values, $rows->fieldsOf('product', 900001, 'fr_FR'));

        $rows->removeOfItem('product', 900001);
        $rows->assign('product', 900001, 'recipe');
        self::assertEquals(new StoredItemFields(), $rows->fieldsOf('product', 900001, 'fr_FR'));
        self::assertSame([], $rows->fieldLocales('product', 900001));
        self::assertEquals($values, $rows->fieldsOf('product', 900002, 'fr_FR'));
    }

    public function testAnItemWithoutATemplateIsRefusedValuesAndHasNoneToPublish(): void
    {
        $this->templateRows()->publishFields('product', 900001, 'fr_FR');
        self::assertNull($this->templateRows()->pageTypeOf('product', 900001));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('follows no page template');

        $this->templateRows()->saveDraftFields('product', 900001, 'fr_FR', new WrittenFields('{"serves":4}', null));
    }

    public function testTheValuesMoveNoDateOfTheLink(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $this->templateRows()->assign('product', 900001, 'recipe');

        self::mockTime('2026-06-02 11:30:00');
        $this->templateRows()->saveDraftFields('product', 900001, 'fr_FR', new WrittenFields('{"serves":4}', '{"tip":"Chaud"}'));
        $this->templateRows()->publishFields('product', 900001, 'fr_FR');

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedLinkDates('product', 900001));
    }

    /**
     * The links of the cases, the ones a site may hold already left out.
     *
     * @return list<StoredItemTemplate>
     */
    private function ownLinks(): array
    {
        return array_values(array_filter($this->templateRows()->all(), static fn (StoredItemTemplate $link): bool => $link->itemId > 900000));
    }
}
