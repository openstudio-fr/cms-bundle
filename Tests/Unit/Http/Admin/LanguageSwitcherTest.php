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

namespace OpenStudio\CmsBundle\Tests\Unit\Http\Admin;

use OpenStudio\CmsBundle\Http\Admin\LanguageSwitcher;
use OpenStudio\CmsBundle\Locale\Language;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;

final class LanguageSwitcherTest extends TestCase
{
    public function testItOffersTheActiveLanguagesOnlyAndMarksTheOneBeingEdited(): void
    {
        $entries = $this->switcher(Request::create('/forms/4'))->entries('fr_FR');

        self::assertSame(['fr_FR', 'en_US'], array_column($entries, 'locale'), 'The language switched off is not offered.');
        self::assertSame([true, false], array_column($entries, 'current'));
        self::assertSame(['fr', 'en'], array_column($entries, 'code'));
        self::assertSame(['Français', 'English'], array_column($entries, 'title'));
    }

    public function testEachLinkLeadsToTheSameScreenWithTheLocaleReplacedAndTheRestKept(): void
    {
        $request = Request::create('/forms/4?edit_locale=fr_FR&page=2&status=all');
        $request->attributes->set('_route', 'forms_edit');
        $request->attributes->set('_route_params', ['id' => 4]);

        $entries = $this->switcher($request)->entries('fr_FR');

        self::assertSame('/forms/4?edit_locale=en_US&page=2&status=all', $entries[1]['url']);
        self::assertSame('/forms/4?edit_locale=fr_FR&page=2&status=all', $entries[0]['url']);
    }

    public function testWithoutARouteTheLinksGoNowhere(): void
    {
        $entries = $this->switcher(null)->entries('fr_FR');

        self::assertSame(['#', '#'], array_column($entries, 'url'));
    }

    private function switcher(?Request $request): LanguageSwitcher
    {
        $stack = new RequestStack();

        if ($request instanceof Request) {
            $stack->push($request);
        }

        $routes = new RouteCollection();
        $routes->add('forms_edit', new Route('/forms/{id}'));

        return new LanguageSwitcher(
            new InMemoryLanguages([
                new Language('fr_FR', 'fr', 'Français'),
                new Language('en_US', 'en', 'English'),
                new Language('de_DE', 'de', 'Deutsch', active: false),
            ]),
            $stack,
            new UrlGenerator($routes, new RequestContext()),
        );
    }
}
