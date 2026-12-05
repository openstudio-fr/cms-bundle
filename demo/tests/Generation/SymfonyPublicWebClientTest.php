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

namespace App\Tests\Generation;

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Generation\Tool\ReadUrlTool;
use OpenStudio\CmsBundle\Symfony\Generation\SymfonyPublicWebClient;
use OpenStudio\CmsBundle\Tests\Contract\Generation\PublicWebClientContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The client a Symfony application lends the generator to read the web: its own, guarded, with no redirect followed by
 * the client and the time of a request bounded.
 */
final class SymfonyPublicWebClientTest extends KernelTestCase
{
    use PublicWebClientContract;

    protected function webClient(): PublicWebClient
    {
        $client = self::getContainer()->get('test.'.PublicWebClient::class);
        self::assertInstanceOf(SymfonyPublicWebClient::class, $client);

        return $client;
    }

    public function testTheClientOfTheApplicationIsAskedWithNoRedirectAndABoundedTime(): void
    {
        $asked = [];
        $application = new MockHttpClient(static function (string $method, string $url, array $options) use (&$asked): MockResponse {
            $asked[] = ['url' => $url, 'max_redirects' => $options['max_redirects'], 'timeout' => $options['timeout'], 'max_duration' => $options['max_duration']];

            return new MockResponse('<p>Public.</p>', ['response_headers' => ['Content-Type' => 'text/html']]);
        });

        $page = (new ReadUrlTool(new SymfonyPublicWebClient($application)))->read('https://93.184.215.14/');

        self::assertSame('Public.', $page->text, 'A public address is read through the client of the application.');
        self::assertSame([['url' => 'https://93.184.215.14/', 'max_redirects' => 0, 'timeout' => SymfonyPublicWebClient::IDLE_TIMEOUT, 'max_duration' => SymfonyPublicWebClient::MAX_DURATION]], $asked);
    }

    public function testTheClientFollowsNoRedirectSoTheToolChecksEveryHop(): void
    {
        $asked = [];
        $application = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            $asked[] = $url;

            return str_ends_with($url, '/go')
                ? new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://1.1.1.1/elsewhere']])
                : new MockResponse('<p>Elsewhere.</p>', ['response_headers' => ['Content-Type' => 'text/html']]);
        });

        $page = (new ReadUrlTool(new SymfonyPublicWebClient($application)))->read('https://93.184.215.14/go', ['93.184.215.14']);

        self::assertSame('url_not_allowed', $page->errorCode, 'The hop leaves the hosts the caller named: the tool refuses it, which it can only do if the client hands it the redirect.');
        self::assertSame(['https://93.184.215.14/go'], $asked);
    }

    public function testARedirectToTheInsideIsRefusedAtItsHop(): void
    {
        $application = new MockHttpClient(static fn (string $method, string $url): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'http://169.254.169.254/latest/meta-data/']]));

        $page = (new ReadUrlTool(new SymfonyPublicWebClient($application)))->read('https://93.184.215.14/go');

        self::assertSame('blocked_address', $page->errorCode, 'The client follows no redirect: the tool asks for the hop, and the guard refuses it.');
    }
}
