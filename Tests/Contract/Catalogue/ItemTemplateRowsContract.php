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
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;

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
