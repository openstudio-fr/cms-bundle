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

namespace OpenStudio\CmsBundle\Generation\Component;

use OpenStudio\CmsBundle\Content\PickedRecord;

/**
 * The products, categories and folders of the shop of the host that the sample of a component may name. A host that
 * sells nothing holds none: it offers none and shows none, and the generator of components is told of no such record.
 */
interface CatalogueSamples
{
    /**
     * The records of the kind the site shows, the most recent first, at most `$limit`, each named by its title in the
     * first of the locales that has one (a product followed by its reference). A form, a menu or a kind the host does
     * not know gives nothing.
     *
     * @param list<string> $locales the locale of the sample, then the default one of the site
     *
     * @return list<SampleRecord>
     */
    public function offered(PickedRecord $kind, int $limit, array $locales): array;

    /**
     * Those of these ids that name a record of the kind the site shows; a form, a menu or a kind the host does not know
     * gives nothing.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function shown(PickedRecord $kind, array $ids): array;
}
