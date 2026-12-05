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

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GeneratorAvailabilityContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The availability of the generator on a Symfony application: there is none until the generator port is served
 * (step 7), so no usage is available and the screens draw no button that calls it.
 */
final class GeneratorAvailabilityTest extends KernelTestCase
{
    use GeneratorAvailabilityContract;

    protected function availability(): GeneratorAvailability
    {
        $availability = self::getContainer()->get('test.'.GeneratorAvailability::class);
        self::assertInstanceOf(GeneratorAvailability::class, $availability);

        return $availability;
    }

    protected function drawn(string $usage): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate(\sprintf("{{ cms_ai_available('%s') ? 'yes' : 'no' }}", $usage))->render();
    }

    protected function expected(): array
    {
        return [
            'theliacms.page_generation' => false,
            'theliacms.page_translation' => false,
            'theliacms.component' => false,
            'theliacms.text' => false,
        ];
    }
}
