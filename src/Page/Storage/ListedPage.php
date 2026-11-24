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
 * A page of a public list: the row of the page, its texts in the language asked and the date its content was
 * published in it. What the list is allowed to show is still StoredPage::isLive(): the port only leaves out what no
 * date can bring back (bin, hidden, model, no published content in the language).
 */
final readonly class ListedPage
{
    public function __construct(
        public StoredPage $page,
        public StoredPageTexts $texts,
        public ?\DateTimeImmutable $publishedAt,
    ) {
    }
}
