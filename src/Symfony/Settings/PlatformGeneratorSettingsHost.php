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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the settings screen knows of the generator of a Symfony host that has the AI configured: there is one, the usages
 * with no model are the reasons it cannot serve all of them, and it has no screen of its own, the configuration of the
 * application is where it is set.
 */
final readonly class PlatformGeneratorSettingsHost implements GeneratorSettingsHost
{
    public function __construct(
        private AiConfiguration $configuration,
        private TranslatorInterface $translator,
    ) {
    }

    public function hasGenerator(): bool
    {
        return true;
    }

    public function unavailableReasons(): array
    {
        return array_map(
            fn ($usage): string => $this->translator->trans(
                'No model is set for the usage %usage%, nor for its %range% range: set one under "models" or "usages" of openstudio_cms.ai.',
                ['%usage%' => $usage->id, '%range%' => AiConfiguration::rangeOf($usage->tier)],
                TranslationDomain::NAME,
            ),
            $this->configuration->usagesWithoutModel(),
        );
    }

    public function settingsAddress(): ?string
    {
        return null;
    }
}
