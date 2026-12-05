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

namespace App\Tests\Generation;

use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Symfony\Generation\ConfiguredAiSettingsWording;
use OpenStudio\CmsBundle\Tests\Contract\Generation\AiSettingsWordingContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * A Symfony application sets its AI up under `openstudio_cms.ai`, with or without an AI given: the sentences say so,
 * never the AI settings of Thelia, and the application translates them.
 */
final class AiSettingsWordingTest extends KernelTestCase
{
    use AiSettingsWordingContract;

    public function testTheWordingIsTheOneOfTheConfiguration(): void
    {
        self::assertInstanceOf(ConfiguredAiSettingsWording::class, $this->wording());
    }

    protected function wording(): AiSettingsWording
    {
        $wording = self::getContainer()->get('test.'.AiSettingsWording::class);
        self::assertInstanceOf(AiSettingsWording::class, $wording);

        return $wording;
    }

    protected function placeOfTheAi(): string
    {
        return 'openstudio_cms.ai';
    }

    protected function placeOfAnotherHost(): string
    {
        return 'of Thelia';
    }

    protected function catalogues(): array
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $root = \dirname(__DIR__, 3);

        return [
            'en_US' => require $root.'/translations/openstudio_cms.en_US.php',
            'fr_FR' => require $root.'/translations/openstudio_cms.fr_FR.php',
            'fr_FR of the application' => $translator->getCatalogue('fr_FR')->all(TranslationDomain::NAME),
        ];
    }
}
