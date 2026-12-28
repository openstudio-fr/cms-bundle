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

namespace OpenStudio\CmsBundle\Catalogue;

/**
 * How an export names an item of the shop so that another site finds it: the
 * ids of two shops have nothing in common, their references and addresses do.
 */
interface CatalogueItemKeys
{
    /**
     * @return array{reference?: string, slug?: string, urls: array<string, string>} the addresses by locale
     */
    public function keyOf(CatalogueItemType $type, int $id): array;

    /**
     * The id of the item the key names on this site, or null when none matches.
     *
     * @param array<string, mixed> $key
     */
    public function find(CatalogueItemType $type, array $key): ?int;
}
