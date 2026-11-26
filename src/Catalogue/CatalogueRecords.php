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
 * The records of the shop a document may name: its products, categories and folders.
 *
 * A host that sells nothing holds none of them, and a reference to one is a broken link there. Only the existence is
 * asked: the document checker leaves out what the site does not hold.
 */
interface CatalogueRecords
{
    public const string PRODUCT = 'product';
    public const string CATEGORY = 'category';
    public const string FOLDER = 'folder';

    /**
     * Those of these ids that are a record of the kind, in ascending order, each once; an id that is none, a kind this
     * port does not know and an empty list give nothing.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function existing(string $kind, array $ids): array;
}
