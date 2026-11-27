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

namespace OpenStudio\CmsBundle\Symfony\Form;

use OpenStudio\CmsBundle\Form\Mail\MailDelivery;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * The mails of a form, sent by the mailer component when the application has one (`symfony/mailer`, a transport
 * configured). An application without one gets no mail: each mail is skipped and said in the log, the message itself is
 * kept and the visitor told as usual.
 */
final readonly class SymfonyMailDelivery implements MailDelivery
{
    public function __construct(
        private LoggerInterface $logger,
        private ?MailerInterface $mailer = null,
    ) {
    }

    public function deliver(array $from, array $to, string $subject, string $htmlBody, string $textBody, array $replyTo): void
    {
        if (null === $this->mailer) {
            $this->logger->warning('Thelia CMS: a form mail was not sent, this application has no mailer (install symfony/mailer and configure a transport): {subject}', ['subject' => $subject]);

            return;
        }

        $email = (new Email())
            ->from(...self::addresses($from))
            ->to(...self::addresses($to))
            ->subject($subject)
            ->html($htmlBody)
            ->text($textBody)
            ->replyTo(...self::addresses($replyTo));

        $this->mailer->send($email);
    }

    /**
     * @param array<string, string> $named address => name
     *
     * @return list<Address>
     */
    private static function addresses(array $named): array
    {
        $addresses = [];

        foreach ($named as $address => $name) {
            $addresses[] = new Address((string) $address, $name);
        }

        return $addresses;
    }
}
