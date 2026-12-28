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

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * How much of an archive is read, all its files together. A file has a ceiling of its own besides, the one of the screen
 * it would be sent on.
 */
final readonly class ArchiveLimits
{
    /** The parameters of the container a site sets to raise or lower the ceilings. */
    public const string MAXIMUM_BYTES = 'openstudio_cms.transfer_max_bytes';
    public const string MAXIMUM_FILES = 'openstudio_cms.transfer_max_files';

    public const int DEFAULT_BYTES = 1_073_741_824;
    public const int DEFAULT_FILES = 5_000;

    public function __construct(
        public int $maximumBytes = self::DEFAULT_BYTES,
        public int $maximumFiles = self::DEFAULT_FILES,
    ) {
        if ($maximumBytes < 1 || $maximumFiles < 1) {
            throw new \InvalidArgumentException(\sprintf('The parameters %s and %s must be at least 1.', self::MAXIMUM_BYTES, self::MAXIMUM_FILES));
        }
    }

    public static function fromParameters(ParameterBagInterface $parameters): self
    {
        return new self(
            $parameters->has(self::MAXIMUM_BYTES) ? (int) $parameters->get(self::MAXIMUM_BYTES) : self::DEFAULT_BYTES,
            $parameters->has(self::MAXIMUM_FILES) ? (int) $parameters->get(self::MAXIMUM_FILES) : self::DEFAULT_FILES,
        );
    }
}
