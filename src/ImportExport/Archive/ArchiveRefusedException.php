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

use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * The archive as a whole is not one an import reads: nothing of it is imported.
 */
final class ArchiveRefusedException extends \InvalidArgumentException
{
    public function __construct(
        public readonly TranslatableText $text,
        ?\Throwable $previous = null,
    ) {
        parent::__construct((string) $text, 0, $previous);
    }

    public static function because(string $template, string|int|float|TranslatableText ...$values): self
    {
        return new self(TranslatableText::of($template, ...$values));
    }
}
