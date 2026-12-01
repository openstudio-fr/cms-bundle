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

namespace OpenStudio\CmsBundle\Media\Video;

/**
 * Where a conversion waits until the host runs it. A conversion pushed is
 * converted by `VideoConverter::convert()`, once, later than the push or at
 * once: the host says when. The row of the conversion is written before the
 * push; a push never throws for a conversion that fails, the failure is on the
 * row.
 */
interface VideoConversionQueue
{
    public function push(int $conversionId): void;
}
