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

namespace App\Tests\Showcase;

use App\Tests\Admin\ScreenHost;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\UxShowcaseBundle\OpenStudioUxShowcaseBundle;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * An application that has the showcase in its `vendor/` and has not registered its bundle (the case of an environment
 * that leaves it out, `DEMO_NO_SHOWCASE=1` here): the container compiles, the screens of the CMS answer as before and draw
 * no link to a showcase that is not there.
 */
final class WithoutShowcaseTest extends WebTestCase
{
    use ScreenHost;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $_SERVER['DEMO_NO_SHOWCASE'] = $_ENV['DEMO_NO_SHOWCASE'] = '1';
        putenv('DEMO_NO_SHOWCASE=1');
        $this->startScreenHost();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['DEMO_NO_SHOWCASE'], $_ENV['DEMO_NO_SHOWCASE']);
        putenv('DEMO_NO_SHOWCASE');
        self::ensureKernelShutdown();

        parent::tearDown();
    }

    public function testTheKernelHasNotRegisteredTheShowcase(): void
    {
        self::assertArrayNotHasKey('OpenStudioUxShowcaseBundle', self::getContainer()->getParameter('kernel.bundles'));
        self::assertTrue(class_exists(OpenStudioUxShowcaseBundle::class), 'The package is installed: only its bundle is left out.');
        self::assertSame(404, $this->sendRequest('GET', '/_showcase/'), 'Its routes are not imported.');
    }

    public function testTheScreensOfTheComponentsAnswerAndLinkToNoShowcase(): void
    {
        $list = $this->openScreen('/admin/cms/components');
        self::assertSame(0, $list->filterXPath('//*[@data-testid="cms-components-toolkit"]')->count());

        $component = $this->openScreen('/admin/cms/components/'.RichTextSection::NAME);
        self::assertSame(0, $component->filterXPath('//*[@data-testid="cms-component-toolkit"]')->count());
    }

    public function testTheSignedPreviewOfAComponentIsStillServed(): void
    {
        $address = $this->twigEnvironment()->createTemplate("{{ cms_component_preview('cms:richtext') }}")->render();

        self::assertSame(200, $this->sendRequest('GET', $address));
    }

    private function twigEnvironment(): \Twig\Environment
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(\Twig\Environment::class, $twig);

        return $twig;
    }
}
