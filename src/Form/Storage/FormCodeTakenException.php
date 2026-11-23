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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * A form already holds the code, even one that took it a moment before, or one in the bin: the
 * unique index of the storage said so.
 */
final class FormCodeTakenException extends \RuntimeException
{
}
