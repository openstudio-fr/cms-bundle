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
 * A page of the back-office list: its row and its texts in the language listed, of which the list reads the title
 * only (the other columns of `$texts` are not read: they stay empty). A page with no row of texts in the language has
 * empty texts, as `PageRows::textsIn()` gives.
 */
final readonly class AdminListedPage
{
    public function __construct(
        public StoredPage $page,
        public StoredPageTexts $texts,
    ) {
    }
}
