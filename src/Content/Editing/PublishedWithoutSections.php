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

namespace OpenStudio\CmsBundle\Content\Editing;

/**
 * A content that may have something to put online besides its sections: the values of its fields. Answered by the
 * `ContentTarget` of such a family; the draft of any other is refused its publication while it holds no section.
 */
interface PublishedWithoutSections
{
    public function hasMoreThanSections(): bool;
}
