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

namespace App\Tests\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;
use OpenStudio\CmsBundle\Symfony\Catalogue\NoItemTemplateRows;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A Symfony application has no catalogue items: none follows a page template, and giving one is refused.
 */
final class NoItemTemplateRowsTest extends KernelTestCase
{
    public function testEveryReadAnswersEmpty(): void
    {
        self::assertNull($this->rows()->pageTypeOf('product', 1));
        self::assertSame([], $this->rows()->all());
        self::assertSame([], $this->rows()->countsByPageType());
        self::assertNull($this->rows()->fieldsOf('product', 1, 'fr_FR'));
        self::assertSame([], $this->rows()->fieldLocales('product', 1));
    }

    #[DataProvider('writes')]
    public function testEveryWriteIsAMistakeOfTheCaller(\Closure $write): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('no catalogue items');

        $write($this->rows());
    }

    /**
     * @return iterable<string, array{\Closure(ItemTemplateRows): mixed}>
     */
    public static function writes(): iterable
    {
        yield 'assign' => [static fn (ItemTemplateRows $rows) => $rows->assign('product', 1, 'recipe')];
        yield 'saveDraftFields' => [static fn (ItemTemplateRows $rows) => $rows->saveDraftFields('product', 1, 'fr_FR', new WrittenFields(null, null))];
        yield 'publishFields' => [static fn (ItemTemplateRows $rows) => $rows->publishFields('product', 1, 'fr_FR')];
        yield 'overwriteFields' => [static fn (ItemTemplateRows $rows) => $rows->overwriteFields('product', 1, 'fr_FR', new StoredItemFields())];
        yield 'removeOfItem' => [static fn (ItemTemplateRows $rows) => $rows->removeOfItem('product', 1)];
    }

    private function rows(): ItemTemplateRows
    {
        $rows = self::getContainer()->get('test.'.ItemTemplateRows::class);
        self::assertInstanceOf(NoItemTemplateRows::class, $rows);

        return $rows;
    }
}
