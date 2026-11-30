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

namespace OpenStudio\CmsBundle\Http\Admin;

use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the templates of the screens ask of their host, the same on every host: the address and the version of an
 * asset (`cms_asset()`, `cms_asset_version()`), the token of a write (`cms_admin_token()`), the entries of the
 * navigation (`cms_admin_navigation()`) the languages of the switcher (`cms_admin_languages()`) and whether a screen exists on the host (`cms_route_exists()`).
 */
final class AdminTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly AdminAssets $assets,
        private readonly AdministratorAccess $access,
        private readonly AdminNavigation $navigation,
        private readonly UrlGeneratorInterface $urls,
        private readonly LanguageSwitcher $switcher,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('cms_asset', $this->assets->url(...)),
            new TwigFunction('cms_asset_version', $this->assets->version(...)),
            new TwigFunction('cms_admin_token', $this->access->writeToken(...)),
            new TwigFunction('cms_admin_navigation', $this->navigation->entries(...)),
            new TwigFunction('cms_admin_languages', $this->switcher->entries(...)),
            new TwigFunction('cms_route_exists', $this->routeExists(...)),
        ];
    }

    /**
     * A route that needs parameters exists all the same: only an unknown name answers no.
     */
    private function routeExists(string $name): bool
    {
        try {
            $this->urls->generate($name);
        } catch (RouteNotFoundException) {
            return false;
        } catch (\Throwable) {
            return true;
        }

        return true;
    }
}
