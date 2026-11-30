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

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The languages a screen can be edited in, as links to the same screen: the current route and its parameters, the
 * query of the request kept, `edit_locale` replaced. Only the languages the site offers are listed.
 */
final readonly class LanguageSwitcher
{
    public function __construct(
        private Languages $languages,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return list<array{locale: string, code: string, title: string, current: bool, url: string}>
     */
    public function entries(string $editedLocale): array
    {
        $request = $this->requests->getCurrentRequest();
        $route = (string) $request?->attributes->get('_route', '');
        $parameters = [];

        if (null !== $request) {
            /** @var array<string, mixed> $routeParameters */
            $routeParameters = $request->attributes->get('_route_params', []);
            $parameters = [...$request->query->all(), ...$routeParameters];
        }

        $entries = [];

        foreach ($this->languages->active() as $language) {
            $entries[] = [
                'locale' => $language->locale,
                'code' => $language->code,
                'title' => $language->title,
                'current' => $language->locale === $editedLocale,
                'url' => '' === $route ? '#' : $this->urls->generate($route, [...$parameters, EditedLocale::PARAMETER => $language->locale]),
            ];
        }

        return $entries;
    }
}
