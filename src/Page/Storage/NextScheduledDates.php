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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * The next dates, after a moment, at which the pages online change with nobody writing: a publication date and a
 * removal date still to come, among the pages visible, out of the bin and ordinary.
 */
final readonly class NextScheduledDates
{
    public function __construct(
        public ?\DateTimeImmutable $publication,
        public ?\DateTimeImmutable $removal,
    ) {
    }
}
