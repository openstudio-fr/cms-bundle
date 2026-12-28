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

/**
 * Why a file of an archive is left out, the import going on without it.
 */
enum FileRefusal
{
    case Path;
    case Missing;
    case Unreadable;
    case TooHeavy;
    case Checksum;

    public function message(): string
    {
        return match ($this) {
            self::Path => 'its path in the archive is not one an export writes.',
            self::Missing => 'the archive does not hold it.',
            self::Unreadable => 'it cannot be read in the archive.',
            self::TooHeavy => 'it is heavier than a file of its kind may be.',
            self::Checksum => 'its content is not the one the export wrote down.',
        };
    }
}
