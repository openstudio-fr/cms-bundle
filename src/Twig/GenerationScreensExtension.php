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

namespace OpenStudio\CmsBundle\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the screens of the generator ask in a template: `cms_text_brief(location)`, the button that writes a rich-text
 * field from a brief (the relay `@CmsAdmin/_editor_scripts` of a Symfony host); `cms_ai_settings_sentence(name)`, the
 * sentence of the host that sends to where its AI is set up, a case of `AiSettingsSentence`, to translate;
 * `cms_ai_documentation(name)`, a phrase of the help pages that names the AI of the host, a case of `AiDocumentationPhrase`.
 */
final class GenerationScreensExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('cms_text_brief', [GenerationScreensRuntime::class, 'textBrief'], ['is_safe' => ['html']]),
            new TwigFunction('cms_ai_settings_sentence', [GenerationScreensRuntime::class, 'aiSettingsSentence']),
            new TwigFunction('cms_ai_documentation', [GenerationScreensRuntime::class, 'aiDocumentation']),
        ];
    }
}
