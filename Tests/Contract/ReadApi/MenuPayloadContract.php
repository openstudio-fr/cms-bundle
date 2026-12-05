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

namespace OpenStudio\CmsBundle\Tests\Contract\ReadApi;

use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\ReadApi\MenuPayload;

/**
 * What the read API says of a menu, on whichever host plays it: two languages, a nested entry, an entry that links
 * nowhere, a menu that does not exist.
 */
trait MenuPayloadContract
{
    abstract protected function menuPayload(): MenuPayload;

    abstract protected function menus(): MenuRows;

    abstract protected function menuCache(): MenuCache;

    public function testAMenuIsGivenInTheLanguageAskedWithItsNestedEntriesAndItsHeadings(): void
    {
        $menu = $this->menus()->menuOf('api-5g1', '');
        $menuId = null === $menu ? $this->menus()->addMenu('api-5g1', '', true) : $menu->id;
        $this->menus()->clearEntries($menuId);
        $contact = $this->menus()->addEntry($menuId, new MenuEntryValues(0, 1, 'url', null, 'https://example.com/contact', true), ['fr_FR' => 'Contact', 'en_US' => 'Contact us']);
        $this->menus()->addEntry($menuId, new MenuEntryValues($contact, 1, 'url', null, 'https://example.com/plans'), ['fr_FR' => 'Nos offres', 'en_US' => 'Our plans']);
        $group = $this->menus()->addEntry($menuId, new MenuEntryValues(0, 2, 'none'), ['fr_FR' => 'Groupe sans lien', 'en_US' => 'Group with no link']);
        $this->menus()->addEntry($menuId, new MenuEntryValues($group, 1, 'url', null, 'https://example.com/q?a=1&b=2'), ['fr_FR' => 'Q&R', 'en_US' => 'Q&A']);
        $this->menuCache()->invalidate();

        self::assertSame([
            'code' => 'api-5g1',
            'locale' => 'fr_FR',
            'items' => [
                ['label' => 'Contact', 'url' => 'https://example.com/contact', 'blank' => true, 'children' => [
                    ['label' => 'Nos offres', 'url' => 'https://example.com/plans', 'blank' => false, 'children' => []],
                ]],
                ['label' => 'Groupe sans lien', 'url' => null, 'blank' => false, 'children' => [
                    ['label' => 'Q&R', 'url' => 'https://example.com/q?a=1&b=2', 'blank' => false, 'children' => []],
                ]],
            ],
        ], $this->menuPayload()->of('api-5g1', 'fr_FR'));

        $english = $this->menuPayload()->of('api-5g1', 'en_US');
        self::assertSame('en_US', $english['locale']);
        self::assertSame(['Contact us', 'Group with no link'], array_column($english['items'], 'label'));
        self::assertSame('Our plans', $english['items'][0]['children'][0]['label']);

        $this->menus()->clearEntries($menuId);
        $this->menuCache()->invalidate();
    }

    public function testAMenuThatDoesNotExistHasNoItem(): void
    {
        self::assertSame(['code' => 'nowhere-5g1', 'locale' => 'en_US', 'items' => []], $this->menuPayload()->of('nowhere-5g1', 'en_US'));
    }
}
