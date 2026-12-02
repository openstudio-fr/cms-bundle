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

namespace OpenStudio\CmsBundle\Menu\Admin;

use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;

/**
 * Whether the record a menu entry is given can be its target: the form takes
 * a number typed or picked by a search, no longer one of the options of a
 * select, so the server checks what the select used to.
 *
 * An offline record is a target: the menu leaves the entry out until it goes
 * online. A page in the bin is not: it is restored first, or another chosen.
 */
final readonly class MenuTargetCheck
{
    private const string MISSING = 'Nothing has this number any more. Search it again by its title.';

    public function __construct(
        private PickablePages $pages,
        private CatalogueMenuTargets $catalogue,
    ) {
    }

    /**
     * The reason to refuse the record, untranslated; null when it is a target.
     *
     * A page is read by the pickable pages (the only kind that can be in the bin); a content, folder, category or
     * product by the port of the catalogue, which holds none on a host without a shop.
     */
    public function refusal(MenuTargetType $type, int $id, string $locale): ?string
    {
        if ($id <= 0) {
            return self::MISSING;
        }

        return match ($type) {
            MenuTargetType::Page => $this->pageRefusal($id, $locale),
            MenuTargetType::Content, MenuTargetType::Folder, MenuTargetType::Category, MenuTargetType::Product => null === $this->catalogue->find($type, $id, $locale) ? self::MISSING : null,
            MenuTargetType::Url, MenuTargetType::None => self::MISSING,
        };
    }

    private function pageRefusal(int $id, string $locale): ?string
    {
        $page = $this->pages->find($id, $locale);

        return match (true) {
            null === $page => self::MISSING,
            $page->binned => 'This page is in the bin. Restore it or choose another page.',
            default => null,
        };
    }
}
