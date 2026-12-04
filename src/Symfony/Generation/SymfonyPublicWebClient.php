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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The client of the application (`http_client`, when it has one; else a new one), wrapped so that the generator reads
 * the public web only: the private, loopback, link-local and reserved ranges refused when the name is resolved, no
 * redirect followed by the client (ReadUrlTool checks every hop), and the time of a request bounded.
 */
final readonly class SymfonyPublicWebClient implements PublicWebClient
{
    /** Seconds without a byte before a request is given up. */
    public const float IDLE_TIMEOUT = 10.0;

    /** Seconds a request may last in all, headers and body. */
    public const float MAX_DURATION = 30.0;

    public function __construct(
        private ?HttpClientInterface $client = null,
    ) {
    }

    public function client(): HttpClientInterface
    {
        return (new NoPrivateNetworkHttpClient($this->client ?? HttpClient::create(), IpUtils::PRIVATE_SUBNETS))->withOptions([
            'max_redirects' => 0,
            'timeout' => self::IDLE_TIMEOUT,
            'max_duration' => self::MAX_DURATION,
        ]);
    }
}
