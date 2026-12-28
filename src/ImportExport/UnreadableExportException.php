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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * A file that is not the export of a site, or one this version does not read, with the reason an administrator is given.
 */
final class UnreadableExportException extends \InvalidArgumentException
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
