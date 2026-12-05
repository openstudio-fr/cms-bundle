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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;

/**
 * The absolute addresses of pages, from addresses and languages held in
 * memory, for the unit tests of the code that gives them out.
 */
final readonly class InMemoryPageUrls implements PageUrls
{
    public function __construct(
        private PageAddresses $addresses,
        private Languages $languages,
        private string $siteUrl = 'https://site.example',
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
        $base = rtrim($this->languages->find($locale)->domain ?? $this->siteUrl, '/');

        return array_map(static fn (string $address): string => $base.'/'.$address, $this->addresses->currentOf($pageIds, $locale));
    }
}
