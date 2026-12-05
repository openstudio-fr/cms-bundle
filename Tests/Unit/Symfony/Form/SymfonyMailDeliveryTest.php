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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Form;

use OpenStudio\CmsBundle\Symfony\Form\SymfonyMailDelivery;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;

final class SymfonyMailDeliveryTest extends TestCase
{
    public function testAMailGoesOutByTheMailerOfTheApplicationWithItsAddressesSubjectAndBodies(): void
    {
        $mailer = new class implements MailerInterface {
            /** @var list<RawMessage> */
            public array $sent = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };

        (new SymfonyMailDelivery(new LineLogger(), $mailer))->deliver(
            ['cms@example.test' => 'The site'],
            ['sales@example.test' => 'Sales', 'support@example.test' => ''],
            'A subject',
            '<p>Body</p>',
            'Body',
            ['jeanne@example.test' => ''],
        );

        self::assertCount(1, $mailer->sent);
        $email = $mailer->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(['cms@example.test'], self::addresses($email->getFrom()));
        self::assertSame('The site', $email->getFrom()[0]->getName());
        self::assertSame(['sales@example.test', 'support@example.test'], self::addresses($email->getTo()));
        self::assertSame(['jeanne@example.test'], self::addresses($email->getReplyTo()));
        self::assertSame('A subject', $email->getSubject());
        self::assertSame('<p>Body</p>', $email->getHtmlBody());
        self::assertSame('Body', $email->getTextBody());
    }

    public function testNoReplyToIsSetWhenNoneIsGiven(): void
    {
        $mailer = new class implements MailerInterface {
            public ?RawMessage $sent = null;

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent = $message;
            }
        };

        (new SymfonyMailDelivery(new LineLogger(), $mailer))->deliver(['cms@example.test' => ''], ['jeanne@example.test' => ''], 'Copy', '<p>Thanks</p>', 'Thanks', []);

        self::assertInstanceOf(Email::class, $mailer->sent);
        self::assertSame([], $mailer->sent->getReplyTo());
    }

    public function testWithNoMailerEachMailIsSkippedAndSaidOnceWithItsSubject(): void
    {
        $logger = new LineLogger();
        $delivery = new SymfonyMailDelivery($logger);

        $delivery->deliver(['cms@example.test' => ''], ['sales@example.test' => ''], 'First', '<p>1</p>', '1', []);
        $delivery->deliver(['cms@example.test' => ''], ['sales@example.test' => ''], 'Second', '<p>2</p>', '2', []);

        self::assertCount(2, $logger->lines);
        self::assertStringContainsString('no mailer', $logger->lines[0]);
        self::assertStringContainsString('First', $logger->lines[0]);
        self::assertStringContainsString('Second', $logger->lines[1]);
    }

    public function testAMailerThatRefusesIsLeftToTheCaller(): void
    {
        $mailer = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Transport down.');
            }
        };

        $this->expectException(\RuntimeException::class);

        (new SymfonyMailDelivery(new LineLogger(), $mailer))->deliver(['cms@example.test' => ''], ['sales@example.test' => ''], 'A subject', '<p>Body</p>', 'Body', []);
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_map(static fn (Address $address): string => $address->getAddress(), array_values($addresses));
    }
}
