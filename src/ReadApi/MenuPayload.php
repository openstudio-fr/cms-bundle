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

namespace OpenStudio\CmsBundle\ReadApi;

use OpenStudio\CmsBundle\Menu\CmsMenuProvider;

/**
 * What the read API says of a menu: what `cms_menu()` gives a theme, as the entries a client draws (label, address,
 * new tab, children), nothing added. An unknown or empty menu has no item.
 */
final readonly class MenuPayload
{
    public function __construct(
        private CmsMenuProvider $menus,
    ) {
    }

    /**
     * @return array{code: string, locale: string, items: list<array<string, mixed>>}
     */
    public function of(string $code, string $locale): array
    {
        return ['code' => $code, 'locale' => $locale, 'items' => $this->items($this->menus->menu($code, $locale))];
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $nodes): array
    {
        return array_values(array_map(
            fn (array $node): array => [
                'label' => $node['label'],
                'url' => $node['url'],
                'blank' => $node['blank'],
                'children' => $this->items($node['children']),
            ],
            $nodes,
        ));
    }
}
