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
 * The frame is 480 pixels high at first and takes the height of the section once it has loaded (a section taller than
 * that is not cut); if the document cannot be read, 480 stays.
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

    /** The height of the frame until its content is measured, and for good when it cannot be (another origin, a policy that forbids the script). */
    public const int FALLBACK_HEIGHT = 480;

    /** The preview is served by the host of the showcase, so its document is readable: the frame takes the height of what it shows. */
    public const string FOLLOW_CONTENT = "try{this.style.height=this.contentDocument.documentElement.scrollHeight+'px'}catch(e){}";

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
                source: \sprintf("<iframe src=\"{{ cms_component_preview('%s') }}\" title=\"%s\" loading=\"lazy\" style=\"display: block; width: 100%%; height: %dpx; border: 0\" onload=\"%s\"></iframe>", $name, $name, self::FALLBACK_HEIGHT, self::FOLLOW_CONTENT),
            );
        }
    }
}
