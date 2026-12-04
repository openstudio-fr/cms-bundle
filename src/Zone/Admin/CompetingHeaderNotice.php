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

namespace OpenStudio\CmsBundle\Zone\Admin;

/**
 * What the content screen of the header zone says about a module of the host that draws in the same place. A host with
 * no such module says nothing.
 */
interface CompetingHeaderNotice
{
    /**
     * The text, already translated, of the module that draws where the zone draws; null when there is none.
     */
    public function note(): ?string;
}
