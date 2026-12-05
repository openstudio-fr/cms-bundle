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

namespace OpenStudio\CmsBundle\Tests\Unit\Page\Admin;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\Admin\PageParentCheck;
use OpenStudio\CmsBundle\Page\PageDescendants;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageReportRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use PHPUnit\Framework\TestCase;

final class PageParentCheckTest extends TestCase
{
    private InMemoryPageRows $pages;

    private PageParentCheck $check;

    protected function setUp(): void
    {
        $this->pages = new InMemoryPageRows();
        $languages = new InMemoryLanguages([new Language('en_US', 'en', 'English')]);
        $this->check = new PageParentCheck(
            new PickablePages(new InMemoryPageReportRows($this->pages, new InMemoryPageContentRows($this->pages), $languages)),
            new PageDescendants($this->pages),
        );
    }

    public function testAPageCannotGoUnderItselfNorUnderAPageBelowIt(): void
    {
        $top = $this->pages->store();
        $child = $this->pages->store(['parent' => $top]);
        $grandchild = $this->pages->store(['parent' => $child]);

        self::assertNotNull($this->check->refusal($top, $top, 'en_US'));
        self::assertNotNull($this->check->refusal($top, $child, 'en_US'));
        self::assertNotNull($this->check->refusal($top, $grandchild, 'en_US'), 'At any depth.');
        self::assertNotNull($this->check->refusal($child, $grandchild, 'en_US'));
    }

    public function testAPageMayGoUnderAnotherOneAndAtTheTopLevel(): void
    {
        $top = $this->pages->store();
        $child = $this->pages->store(['parent' => $top]);
        $other = $this->pages->store();

        self::assertNull($this->check->refusal($child, $other, 'en_US'));
        self::assertNull($this->check->refusal($top, 0, 'en_US'));
        self::assertNull($this->check->refusal($other, $child, 'en_US'), 'A page may go under one that is not below it.');
    }

    public function testAPageToShowIsRefusedWhenItDoesNotExistAndAcceptedWhateverItsPlaceInTheTree(): void
    {
        $top = $this->pages->store();
        $child = $this->pages->store(['parent' => $top]);

        self::assertNotNull($this->check->pageRefusal(999, 'en_US'), 'No such page.');
        self::assertNull($this->check->pageRefusal($child, 'en_US'), 'A page under another is a page like any other.');
        self::assertNull($this->check->pageRefusal(null, 'en_US'));
        self::assertNull($this->check->pageRefusal(0, 'en_US'));
    }

    public function testAPageInTheBinIsRefused(): void
    {
        $binned = $this->pages->store(['deleted_at' => '2026-01-01 10:00:00']);

        self::assertNotNull($this->check->pageRefusal($binned, 'en_US'));
    }
}
