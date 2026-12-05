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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Generation\Tool\ReadUrlTool;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The contract of the client the generator reads the web with: whatever the model asks for, the guard of the host
 * refuses the inside of the network when the name is resolved, before anything is sent. The checks of the address
 * (scheme, port, credentials, hosts, every hop of a redirect) are the tool's, in the core.
 */
trait PublicWebClientContract
{
    /** The client as the host wires it. */
    abstract protected function webClient(): PublicWebClient;

    /**
     * @return iterable<string, array{string}>
     */
    public static function addressesOfTheInside(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/admin'];
        yield 'private 10/8' => ['http://10.0.0.1/'];
        yield 'private 192.168/16' => ['https://192.168.1.10/'];
        yield 'link-local metadata of a cloud' => ['http://169.254.169.254/latest/meta-data/'];
        yield 'loopback in IPv6' => ['http://[::1]/'];
        yield 'a name that resolves to the loopback' => ['http://localhost/'];
    }

    #[DataProvider('addressesOfTheInside')]
    public function testAnAddressOfTheInsideIsRefusedByTheGuardOfTheHost(string $url): void
    {
        $page = (new ReadUrlTool($this->webClient()))->read($url);

        self::assertSame('blocked_address', $page->errorCode, 'The refusal of the guard, not a failed connection.');
        self::assertNull($page->text);
    }
}
