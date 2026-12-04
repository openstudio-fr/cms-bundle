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

namespace OpenStudio\CmsBundle\Generation\Tool;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The HTTP client the generator reads the public web with (ReadUrlTool: a page the brief cites, a picture to import).
 *
 * A host gives a guarded client, never the client of its application as it is: it refuses private, loopback and
 * link-local addresses when the name is resolved (an error whose message holds "is blocked for", the wording of
 * `NoPrivateNetworkHttpClient`), follows no redirect by itself (ReadUrlTool checks and follows every hop), and bounds
 * the time of a request. The Thelia adapter gives the client of the webhooks of its core; the Symfony adapter wraps
 * the client of the application, or a new one, in `NoPrivateNetworkHttpClient`.
 */
interface PublicWebClient
{
    public function client(): HttpClientInterface;
}
