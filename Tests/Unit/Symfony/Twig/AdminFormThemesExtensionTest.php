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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Twig;

use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use OpenStudio\CmsBundle\Symfony\Twig\AdminFormThemesExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * `cms_admin_form_themes` on a Symfony host: the Bootstrap 5 theme without the parameter, the list the host gives, and a
 * refusal that names the parameter for any other value.
 */
final class AdminFormThemesExtensionTest extends TestCase
{
    public function testWithoutTheParameterTheBootstrapThemeIsGiven(): void
    {
        self::assertSame(['cms_admin_form_themes' => ['bootstrap_5_layout.html.twig']], (new AdminFormThemesExtension(new ParameterBag()))->getGlobals());
    }

    public function testTheListOfTheHostIsGivenAsIs(): void
    {
        $extension = new AdminFormThemesExtension(new ParameterBag([SymfonyServices::ADMIN_FORM_THEMES => ['@Phoenix/form.html.twig', 'extra.html.twig']]));

        self::assertSame(['cms_admin_form_themes' => ['@Phoenix/form.html.twig', 'extra.html.twig']], $extension->getGlobals());
    }

    #[DataProvider('invalidValues')]
    public function testAnInvalidValueIsRefusedAtTheFirstRenderWithTheNameOfTheParameter(mixed $value): void
    {
        $extension = new AdminFormThemesExtension(new ParameterBag([SymfonyServices::ADMIN_FORM_THEMES => $value]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(SymfonyServices::ADMIN_FORM_THEMES);

        $extension->getGlobals();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield 'a string' => ['form.html.twig'];
        yield 'an empty list' => [[]];
        yield 'a map' => [['theme' => 'form.html.twig']];
        yield 'an integer element' => [['form.html.twig', 3]];
        yield 'an empty element' => [['form.html.twig', '']];
        yield 'a blank element' => [['form.html.twig', '  ']];
    }
}
