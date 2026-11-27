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

namespace OpenStudio\CmsBundle\Symfony\Twig;

use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `ai_provenance_attributes(mark)`, the function a page template prints the mark of a generated page with. Thelia has the
 * same function in its core; the templates of the module run on both hosts. `cms_ai_label()` is the core's.
 */
final class ProvenanceExtension extends AbstractExtension
{
    public function __construct(
        private readonly ProvenanceMarks $marks,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ai_provenance_attributes', $this->marks->attributes(...), ['is_safe' => ['html']]),
        ];
    }
}
