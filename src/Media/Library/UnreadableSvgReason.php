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
 * Why a document was refused as a drawing: nothing of it is stored.
 */
enum UnreadableSvgReason: string
{
    /** An internal DOCTYPE subset, which can declare entities. */
    case Doctype = 'doctype';
    /** An `ENTITY` declaration. */
    case Entity = 'entity';
    case NotUtf8 = 'not_utf8';
    case MalformedXml = 'malformed_xml';
    /** The root element is not `svg`. */
    case NotSvgRoot = 'not_svg_root';
    /** More than 5 MB, or more than 50 000 elements. */
    case TooLarge = 'too_large';
    /** No `viewBox`, and no `width` and `height` in an absolute unit. */
    case NoDimensions = 'no_dimensions';
}
