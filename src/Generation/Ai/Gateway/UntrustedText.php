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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * A text written by a third party (a joined file, a page read on the web, what a visitor typed). The gateway hands it
 * to the model apart from the messages, wrapped and named by its reference.
 */
final readonly class UntrustedText
{
    public function __construct(
        public UntrustedSource $source,
        public string $content,
        public string $reference,
    ) {
    }
}
