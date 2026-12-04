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

use OpenStudio\CmsBundle\Generation\AiDocumentationPhrase;
use OpenStudio\CmsBundle\Generation\AiSettingsSentence;
use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Generation\Text\Admin\TextBriefScripts;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * The functions of `GenerationScreensExtension`, built when a template first calls one (the button draws a template:
 * the Twig environment cannot be a dependency of an extension).
 */
final readonly class GenerationScreensRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private TextBriefScripts $textBrief,
        private AiSettingsWording $wording,
        private RequestStack $requests,
    ) {
    }

    public function textBrief(string $location): string
    {
        return $this->textBrief->render($location, $this->requests->getMainRequest());
    }

    /**
     * @param string $name the name of a case of `AiSettingsSentence`
     */
    public function aiSettingsSentence(string $name): string
    {
        foreach (AiSettingsSentence::cases() as $sentence) {
            if ($sentence->name === $name) {
                return $this->wording->sentence($sentence);
            }
        }

        throw new \InvalidArgumentException(\sprintf('No sentence of the AI settings is named "%s".', $name));
    }

    /**
     * @param string $name the name of a case of `AiDocumentationPhrase`
     */
    public function aiDocumentation(string $name): string
    {
        foreach (AiDocumentationPhrase::cases() as $phrase) {
            if ($phrase->name === $name) {
                return $this->wording->documentation($phrase);
            }
        }

        throw new \InvalidArgumentException(\sprintf('No phrase of the documentation of the AI is named "%s".', $name));
    }
}
