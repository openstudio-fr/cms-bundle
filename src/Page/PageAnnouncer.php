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
 * The port that tells the host a page went online or offline in a language, once the change is committed.
 * Thelia: the webhooks of the module. Symfony: the events `PagePublished` and `PageTakenOffline`, for the application
 * to listen to. A host that fails to tell it never undoes the change.
 */
interface PageAnnouncer
{
    public function published(int $pageId, string $locale): void;

    public function takenOffline(int $pageId, string $locale): void;
}
