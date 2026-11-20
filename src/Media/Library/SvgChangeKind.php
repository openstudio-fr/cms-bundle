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
 * The six kinds of change the cleaning of a drawing makes.
 */
enum SvgChangeKind: string
{
    /** An element outside the allowed list, an animation, a processing instruction, a child of `title` or `desc`. */
    case RemovedElement = 'removed_element';
    /** An attribute outside the allowed list. */
    case RemovedAttribute = 'removed_attribute';
    /** A reference to a resource outside the document. */
    case ExternalReference = 'external_reference';
    /** A `viewBox` computed from an absolute `width` and `height`. */
    case AddedViewBox = 'added_viewbox';
    /** The SVG namespace, missing from the root. */
    case AddedNamespace = 'added_namespace';
    case RemovedComment = 'removed_comment';
}
