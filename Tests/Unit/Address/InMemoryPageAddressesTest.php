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

namespace OpenStudio\CmsBundle\Tests\Unit\Address;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageAddressesContract;
use OpenStudio\CmsBundle\Tests\Contract\Address\PageUrlsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageAddresses;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageUrls;

/**
 * The doubles the unit tests read addresses from keep the contract of the
 * adapters.
 */
final class InMemoryPageAddressesTest extends TestCase
{
    use PageAddressesContract;
    use PageUrlsContract;

    private ?InMemoryPageAddresses $addresses = null;

    private int $lastPage = 0;

    public function testThePathIsTheStoredAddressRootedAndEmptyWhenThereIsNone(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'atelier/a-propos');
        $urls = $this->servedAt('https://atelier-lune.example', [], $addresses);

        self::assertSame('/atelier/a-propos', $urls->path($page, 'fr_FR'));
        self::assertSame('', $urls->path($page, 'en_US'));
    }

    protected function addresses(): PageAddresses
    {
        return $this->addresses = new InMemoryPageAddresses();
    }

    protected function aPage(): int
    {
        return ++$this->lastPage;
    }

    protected function heldByAnotherObject(string $address): void
    {
        self::assertInstanceOf(InMemoryPageAddresses::class, $this->addresses);
        $this->addresses->heldByAnotherObject($address);
    }

    protected function servedAt(string $siteUrl, array $languages, PageAddresses $addresses): PageUrls
    {
        return new InMemoryPageUrls($addresses, new InMemoryLanguages($languages), $siteUrl);
    }
}
