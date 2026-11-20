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

namespace OpenStudio\CmsBundle\Settings;

/**
 * What the product reads of the configuration of its host: the name of the
 * site and what it says of itself, where its mails come from, its address,
 * and how many messages a sender may post to a form.
 */
interface HostValues
{
    /** The name of the site, as its pages and its mails give it; empty when the host has none. */
    public function siteName(): string;

    /** What the site says of itself, in one line or two; empty when the host has none. */
    public function siteDescription(): string;

    /** The address the mails of the forms come from; empty when the host has none, and then no mail goes. */
    public function senderAddress(): string;

    /**
     * The address of the site (`https://www.example.com`), which absolute
     * links and requests made up in a command are built on; empty when the
     * host has none.
     */
    public function siteUrl(): string;

    public function senderRateLimit(): SenderRateLimit;
}
