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

namespace OpenStudio\CmsBundle\Tests\Unit\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsAdminGuard;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Each section of the back office answers to one right: the view level on it
 * opens the section, and the view level on every other right does not.
 */
final class CmsAdminGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sections(): iterable
    {
        yield 'pages' => ['/admin/cms/pages', CmsResources::PAGE];
        yield 'catalogue' => ['/admin/cms/catalogue/product/12', CmsResources::PAGE];
        yield 'tags' => ['/admin/cms/tags', CmsResources::PAGE];
        yield 'zones' => ['/admin/cms/zones/header', CmsResources::PAGE];
        yield 'documentation' => ['/admin/cms/documentation', CmsResources::PAGE];
        yield 'a section added later' => ['/admin/cms/somewhere-new', CmsResources::PAGE];
        yield 'menus' => ['/admin/cms/menus', CmsResources::MENU];
        yield 'forms' => ['/admin/cms/forms/3', CmsResources::FORM];
        yield 'answers of a form' => ['/admin/cms/forms/3/submissions', CmsResources::FORM_ANSWERS];
        yield 'media' => ['/admin/cms/media', CmsResources::MEDIA];
        yield 'settings' => ['/admin/cms/settings', CmsResources::SETTINGS];
        yield 'skills' => ['/admin/cms/skills', CmsResources::SETTINGS];
        yield 'components' => ['/admin/cms/components', CmsResources::SETTINGS];
        yield 'site styles' => ['/admin/cms/styles/publish', CmsResources::STYLES];
        yield 'import / export' => ['/admin/cms/transfer/export', CmsResources::TRANSFER];
        yield 'custom code' => ['/admin/cms/custom-code', CmsResources::CUSTOM_CODE];
        yield 'pages of a component' => ['/admin/cms/linked-pages/component/hero', CmsResources::SETTINGS];
        yield 'pages of a page type' => ['/admin/cms/linked-pages/page-type/news', CmsResources::SETTINGS];
        yield 'pages of a tag' => ['/admin/cms/linked-pages/tag/4', CmsResources::PAGE];
        yield 'pages of a media' => ['/admin/cms/linked-pages/media/9', CmsResources::MEDIA];
        yield 'pages of an unknown element' => ['/admin/cms/linked-pages/nothing/9', CmsResources::PAGE];
    }

    #[DataProvider('sections')]
    public function testTheViewLevelOnTheRightOfTheSectionOpensIt(string $path, string $right): void
    {
        $this->guard([$right => [AccessLevel::View]])->onKernelController($this->event($path));

        $this->addToAssertionCount(1);
    }

    #[DataProvider('sections')]
    public function testEveryOtherRightLeavesItClosed(string $path, string $right): void
    {
        $others = [];

        foreach (CmsResources::all() as $other) {
            if ($other !== $right) {
                $others[$other] = AccessLevel::cases();
            }
        }

        $this->expectException(AccessDeniedHttpException::class);

        $this->guard($others)->onKernelController($this->event($path));
    }

    public function testTheSourcesOfAPickerOpenToEachSectionThatPicks(): void
    {
        foreach ([CmsResources::PAGE, CmsResources::MENU, CmsResources::FORM, CmsResources::SETTINGS] as $right) {
            $this->guard([$right => [AccessLevel::View]])->onKernelController($this->event('/admin/cms/partials/sources/pages'));
        }

        $this->expectException(AccessDeniedHttpException::class);

        $this->guard([CmsResources::MEDIA => [AccessLevel::View]])->onKernelController($this->event('/admin/cms/partials/sources/pages'));
    }

    /**
     * @param array<string, list<AccessLevel>> $grants
     */
    private function guard(array $grants): CmsAdminGuard
    {
        return new CmsAdminGuard(new InMemoryAdministratorAccess(7, $grants));
    }

    private function event(string $path): ControllerEvent
    {
        return new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            static fn (): Response => new Response(),
            Request::create($path),
            HttpKernelInterface::MAIN_REQUEST,
        );
    }
}
