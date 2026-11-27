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

namespace OpenStudio\CmsBundle\Form\Mail;

/**
 * The port a mail of a form goes through: the host's mailer sends it (Thelia: its mailer factory; Symfony: the mailer
 * component, when the application has one). A host that cannot send throws or skips; the caller never lets that
 * reach the visitor, the message is kept.
 */
interface MailDelivery
{
    /**
     * @param array<string, string> $from    address => name
     * @param array<string, string> $to      address => name
     * @param array<string, string> $replyTo address => name
     */
    public function deliver(array $from, array $to, string $subject, string $htmlBody, string $textBody, array $replyTo): void;
}
