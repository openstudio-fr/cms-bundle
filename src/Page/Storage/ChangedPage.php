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
 * A live page as the dashboard names its last changes: its title in the language asked (null when it holds none) and
 * the day its row was last written.
 */
final readonly class ChangedPage
{
    public function __construct(
        public int $id,
        public ?string $title,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
