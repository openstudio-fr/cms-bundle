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

namespace OpenStudio\CmsBundle\Showcase;

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\UxShowcaseBundle\Example\Example;
use OpenStudio\UxShowcaseBundle\Example\ExampleProviderInterface;

/**
 * One example per component the library offers: a free example whose source is the frame of the signed preview of the
 * bundle (`cms_component_preview()`), which draws the section alone in the theme of the site.
 *
 * Free, because the showcase draws an example of a component with `{{ component(name, props) }}`, which only knows
 * TwigComponents, and the bare page of the showcase carries none of the styles of the theme. A free example has no
 * form to try other values either: the sections are tried in the screens of the CMS.
 *
 * Not autoconfigured (see ShowcaseServices): registered as a provider of the library, it feeds that library only.
 */
final readonly class CmsExampleProvider implements ExampleProviderInterface
{
    public const string SLUG = 'default';

    public function __construct(
        private SectionCatalog $catalog,
    ) {
    }

    /**
     * @return iterable<Example>
     */
    public function getExamples(): iterable
    {
        foreach ($this->catalog->offered() as $name => $definition) {
            if (!CmsComponentLibrary::isListable($name)) {
                continue;
            }

            yield new Example(
                component: $name,
                slug: self::SLUG,
                title: $definition->label(),
                source: \sprintf("<iframe src=\"{{ cms_component_preview('%s') }}\" title=\"%s\" loading=\"lazy\" style=\"display: block; width: 100%%; height: 480px; border: 0\"></iframe>", $name, $name),
            );
        }
    }
}
