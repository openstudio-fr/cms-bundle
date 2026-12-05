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

namespace OpenStudio\CmsBundle\Tests\Unit\Partial;

use OpenStudio\CmsBundle\Partial\EditorSource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class EditorSourceTest extends TestCase
{
    public function testTheAddressOfAnAdminRouteIsGivenToTheEditor(): void
    {
        $routes = new RouteCollection();
        $routes->add('admin.cms.partials.sources.forms', new Route('/admin/cms/partials/sources/forms'));

        self::assertSame('/admin/cms/partials/sources/forms', EditorSource::of(new UrlGenerator($routes, new RequestContext()), 'admin.cms.partials.sources.forms'));
    }

    public function testAHostWithNoAdminScreensGivesAnEmptySourceAndTheBlockStillDraws(): void
    {
        self::assertSame('', EditorSource::of(new UrlGenerator(new RouteCollection(), new RequestContext()), 'admin.cms.partials.sources.forms'));
    }
}
