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

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The client a test gives the generator to read the web with (a mock answering what the test scripts, or a guard
 * built by hand), in the place of the guarded client of the host.
 */
final readonly class FixedWebClient implements PublicWebClient
{
    public function __construct(
        private HttpClientInterface $client,
    ) {
    }

    public function client(): HttpClientInterface
    {
        return $this->client;
    }
}
