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

namespace OpenStudio\CmsBundle\Notice;

/**
 * What the Pages screen tells a shop that already holds contents of its own when the product arrives. A host that has
 * no such contents says nothing.
 */
interface NativeContentBanner
{
    /**
     * How many contents the banner speaks of, or null when it has nothing to say: no content, or the notice was closed.
     */
    public function bannerCount(): ?int;
}
