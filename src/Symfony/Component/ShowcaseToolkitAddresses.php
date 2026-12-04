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

namespace OpenStudio\CmsBundle\Symfony\Component;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\UxShowcaseBundle\Access\ShowcaseAccessInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The component showcase (`openstudio/ux-showcase-bundle`) as the toolkit of a Symfony host: the screens of the components
 * and of the content link to its screen, and to the page of a component in its library.
 *
 * Null where the showcase does not answer: its bundle is not registered in this environment (no access service), its
 * routes are not imported, or its access rule refuses the request in hand (it answers 404 to whoever it refuses, so a
 * link would lead nowhere). Registered only when the showcase is installed (SymfonyServices), otherwise
 * NoToolkitAddresses stands.
 */
final readonly class ShowcaseToolkitAddresses implements ToolkitAddresses
{
    private const string INDEX_ROUTE = 'ux_showcase_index';
    private const string COMPONENT_ROUTE = 'ux_showcase_component';

    public function __construct(
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
        private ?ShowcaseAccessInterface $access = null,
    ) {
    }

    public function url(): ?string
    {
        return $this->address(self::INDEX_ROUTE, []);
    }

    public function component(string $name): ?string
    {
        if (!CmsComponentLibrary::isListable($name)) {
            return null;
        }

        return $this->address(self::COMPONENT_ROUTE, ['library' => CmsComponentLibrary::NAME, 'component' => $name]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function address(string $route, array $parameters): ?string
    {
        $request = $this->requests->getMainRequest();

        if (null === $request || null === $this->access || !$this->access->isGranted($request)) {
            return null;
        }

        try {
            return $this->urls->generate($route, $parameters);
        } catch (ExceptionInterface) {
            return null;
        }
    }
}
