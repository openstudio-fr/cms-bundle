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

namespace OpenStudio\CmsBundle\Symfony\Routing;

use OpenStudio\CmsBundle\Generation\Admin\CmsPageComponentController;
use OpenStudio\CmsBundle\Generation\Admin\ContentGenerationController;
use OpenStudio\CmsBundle\Generation\Component\Admin\SiteComponentGenerationController;
use OpenStudio\CmsBundle\Generation\Text\Admin\TextBriefController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\RouteCollection;

/**
 * The routes of the screens that call the generator, imported by `SymfonyRoutes` under a type of their own: the
 * attribute routes of the four controllers where the host has the AI (`openstudio_cms.ai` given and
 * `symfony/ai-platform` installed, which `SymfonyServices` tells), none otherwise. An absent route is what the screens
 * test (`cms_route_exists()`, `RouteNotFoundException`) to draw no form, link or notice of the generator, so a host
 * without the AI offers nothing that would be refused; and the application that calls `SymfonyRoutes::configure()` has
 * nothing to add.
 */
final class GenerationRoutes extends Loader
{
    /** The type `SymfonyRoutes` imports the routes under. */
    public const string TYPE = 'openstudio_cms_generation';

    /** The controllers of the generation screens, whose attribute routes are served with the AI. */
    public const array CONTROLLERS = [ContentGenerationController::class, CmsPageComponentController::class, SiteComponentGenerationController::class, TextBriefController::class];

    /**
     * @param bool $served whether the host has the AI, and so serves the routes
     */
    public function __construct(
        private readonly bool $served,
        ?string $env = null,
    ) {
        parent::__construct($env);
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();

        if (!$this->served) {
            return $routes;
        }

        foreach (self::CONTROLLERS as $controller) {
            $imported = $this->import($controller, 'attribute');
            \assert($imported instanceof RouteCollection);
            $routes->addCollection($imported);
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::TYPE === $type;
    }
}
