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

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationRunnerContract;

/**
 * What the screens of a Symfony application answer once the generator of pages has run, on the translator of the
 * application. The contract builds the runner on a scripted generator; the runner the container wires on the
 * generator of the core is played by `PageGeneratorTest`.
 */
final class GenerationRunnerTest extends KernelTestCase
{
    use GenerationRunnerContract;

    protected function hostTranslator(): TranslatorInterface
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator;
    }
}
