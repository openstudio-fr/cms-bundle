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

namespace OpenStudio\CmsBundle\Tests\Unit\Content;

use OpenStudio\CmsBundle\Content\Theme\ComponentPropsReader;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSections;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use Twig\Environment;

/**
 * An active front theme of the name given, with the `config/theliacms.yaml`
 * given or none, for the time of a test.
 */
trait InTheme
{
    /**
     * @param \Closure(ThemeComponentSections): void $test
     */
    private function inTheme(string $name, ?string $declaration, \Closure $test, ?Environment $twig = null): void
    {
        $directory = sys_get_temp_dir().'/theliacms-heading-'.bin2hex(random_bytes(4)).'/'.$name;
        mkdir($directory.'/config', 0o777, true);

        try {
            if (null !== $declaration) {
                file_put_contents($directory.'/config/theliacms.yaml', $declaration);
            }

            // As the Thelia adapter answers for the Flexy theme: its toolkit ships a look for each heading.
            $theme = new InMemoryFrontTheme([$directory], headingLooks: 'flexy' === $name);

            $test(new ThemeComponentSections(
                $theme,
                new ComponentPropsReader($twig ?? $this->createStub(Environment::class), $this->createStub(UrlGeneratorInterface::class), $theme),
                new NullLogger(),
                $this->createStub(ComponentRendererInterface::class),
            ));
        } finally {
            @unlink($directory.'/config/theliacms.yaml');
            @rmdir($directory.'/config');
            @rmdir($directory);
            @rmdir(\dirname($directory));
        }
    }
}
