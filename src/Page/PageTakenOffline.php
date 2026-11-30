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

namespace OpenStudio\CmsBundle\Page;

/**
 * A page that was online went offline in a language: dispatched on a Symfony host (the application listens to it),
 * after the commit; on Thelia the webhook tells it.
 */
final readonly class PageTakenOffline
{
    public function __construct(
        public int $pageId,
        public string $locale,
    ) {
    }
}
