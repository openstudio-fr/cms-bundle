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

namespace OpenStudio\CmsBundle\Symfony\Address;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Settings\HostValues;

/**
 * The absolute address of a page on a Symfony application: on the domain of
 * the language when it has one, else on the address of the site the
 * application configures (SiteConfiguration::$siteUrl), in a request or not.
 */
final readonly class ConfiguredPageUrls implements PageUrls
{
    public function __construct(
        private PageAddresses $addresses,
        private Languages $languages,
        private HostValues $site,
    ) {
    }

    public function url(int $pageId, string $locale): ?string
    {
        return $this->urls([$pageId], $locale)[$pageId] ?? null;
    }

    public function path(int $pageId, string $locale): string
    {
        $address = $this->addresses->current($pageId, $locale);

        return null === $address || '' === $address ? '' : '/'.$address;
    }

    public function urls(array $pageIds, string $locale): array
    {
        $base = rtrim($this->languages->find($locale)->domain ?? $this->site->siteUrl(), '/');

        // No address of the site configured: none is made up.
        if ('' === $base) {
            return [];
        }

        return array_map(
            static fn (string $address): string => $base.'/'.$address,
            $this->addresses->currentOf($pageIds, $locale),
        );
    }
}
