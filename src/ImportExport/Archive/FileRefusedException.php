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

namespace OpenStudio\CmsBundle\ImportExport\Archive;

final class FileRefusedException extends \RuntimeException
{
    public function __construct(public readonly FileRefusal $refusal)
    {
        parent::__construct($refusal->message());
    }
}
