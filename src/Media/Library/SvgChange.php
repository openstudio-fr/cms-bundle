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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * One change the cleaning made, and what it concerns, as written in the
 * document: the element or attribute removed (`script`, `onload`), the element
 * that carried a remote reference (`a`, `use`), `?php` for a processing
 * instruction, `!--` for the comments, the namespace or the `viewBox` added.
 */
final readonly class SvgChange
{
    public function __construct(
        public SvgChangeKind $kind,
        public string $subject,
    ) {
    }
}
