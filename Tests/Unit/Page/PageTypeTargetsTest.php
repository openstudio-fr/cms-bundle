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

namespace OpenStudio\CmsBundle\Tests\Unit\Page;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTypeTargetsTest extends TestCase
{
    /** Every template stored before the choice existed, and every value nobody can read. */
    #[DataProvider('pagesOnly')]
    public function testATemplateNobodyOpenedAppliesToPagesOnly(?string $json): void
    {
        $targets = PageTypeTargets::fromJson($json);

        self::assertTrue($targets->isPagesOnly());
        self::assertTrue($targets->toPages());

        foreach (CatalogueItemType::cases() as $type) {
            self::assertFalse($targets->toItems($type), $type->value);
        }

        self::assertNull($targets->toJson(), 'Nothing is stored for a template nobody opened.');
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function pagesOnly(): iterable
    {
        yield 'never written' => [null];
        yield 'empty' => [''];
        yield 'not JSON' => ['product'];
        yield 'not a list' => ['"product"'];
        yield 'nothing ticked' => ['[]'];
        yield 'kinds nobody knows' => ['["brand",3,null]'];
        yield 'pages' => ['["page"]'];
    }

    public function testATemplateAppliesToTheKindsTickedAlone(): void
    {
        $targets = PageTypeTargets::fromArray(['folder', 'product', 'brand']);

        self::assertFalse($targets->toPages());
        self::assertTrue($targets->toItems(CatalogueItemType::Product));
        self::assertTrue($targets->toItems(CatalogueItemType::Folder));
        self::assertFalse($targets->toItems(CatalogueItemType::Category));
        self::assertSame(['product', 'folder'], $targets->toArray(), 'In one order, whatever the one they were ticked in.');
    }

    public function testItReadsBackAsItWasStored(): void
    {
        $targets = PageTypeTargets::fromArray(['product', 'page']);

        self::assertSame('["page","product"]', $targets->toJson());
        self::assertEquals($targets, PageTypeTargets::fromJson($targets->toJson()));
    }
}
