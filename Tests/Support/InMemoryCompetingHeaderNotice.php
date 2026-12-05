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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Zone\Admin\CompetingHeaderNotice;

/**
 * The module of a host that draws where the header zone draws, as a test sets it: a text, or none.
 */
final readonly class InMemoryCompetingHeaderNotice implements CompetingHeaderNotice
{
    public function __construct(
        private ?string $text = null,
    ) {
    }

    public function note(): ?string
    {
        return $this->text;
    }
}
