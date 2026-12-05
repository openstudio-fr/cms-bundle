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

namespace App\Tests\Form;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FormSubmitted;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Tests\Contract\Form\FormSubmissionContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The contract of the rule of a submission, played on the Symfony adapter: DBAL ports, the mailer component with its null
 * transport read through the message logger, the kept submission told as an event.
 */
final class FormSubmissionContractTest extends KernelTestCase
{
    use FormSubmissionContract;

    /** @var list<FormSubmitted> */
    private array $announced = [];

    private ?\Closure $listener = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
        $this->announced = [];
        $this->listener = function (FormSubmitted $submitted): void {
            $this->announced[] = $submitted;
        };
        $this->events()->addListener(FormSubmitted::class, $this->listener);
        $this->mailLog()->reset();
        $this->visitorReads('en_US');
    }

    protected function tearDown(): void
    {
        if (null !== $this->listener) {
            $this->events()->removeListener(FormSubmitted::class, $this->listener);
        }

        $requests = self::getContainer()->get(RequestStack::class);
        \assert($requests instanceof RequestStack);

        while (null !== $requests->getMainRequest()) {
            $requests->pop();
        }

        $this->clean();

        parent::tearDown();
    }

    protected function formRows(): FormRows
    {
        $rows = self::getContainer()->get(DbalFormRows::class);
        self::assertInstanceOf(FormRows::class, $rows);

        return $rows;
    }

    protected function submission(): FormSubmission
    {
        $submission = self::getContainer()->get(FormSubmission::class);
        self::assertInstanceOf(FormSubmission::class, $submission);

        return $submission;
    }

    protected function antiSpam(): AntiSpam
    {
        $antiSpam = self::getContainer()->get(AntiSpam::class);
        self::assertInstanceOf(AntiSpam::class, $antiSpam);

        return $antiSpam;
    }

    protected function events(): EventDispatcherInterface
    {
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);

        return $events;
    }

    protected function visitorReads(string $locale): void
    {
        $requests = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $requests);

        while (null !== $requests->getMainRequest()) {
            $requests->pop();
        }

        $request = Request::create('/contact');
        $request->attributes->set('_cms_locale', $locale);
        $requests->push($request);
    }

    protected function senderLimit(): SenderRateLimit
    {
        $host = self::getContainer()->get(HostValues::class);
        self::assertInstanceOf(HostValues::class, $host);

        return $host->senderRateLimit();
    }

    protected function senderAddress(): string
    {
        $host = self::getContainer()->get(HostValues::class);
        self::assertInstanceOf(HostValues::class, $host);

        return $host->senderAddress();
    }

    protected function senderName(): string
    {
        $host = self::getContainer()->get(HostValues::class);
        self::assertInstanceOf(HostValues::class, $host);

        return $host->siteName();
    }

    protected function hostHasTheAnswersScreen(): bool
    {
        // Since lot 6B1 the screen of the answers is imported by `SymfonyRoutes`.
        return true;
    }

    protected function keptBy(int $formId): array
    {
        $rows = $this->connection()->fetchAllAssociative('SELECT id, email, locale, ip_hash, data FROM '.DbalSubmissionRows::TABLE.' WHERE form_id = ? ORDER BY id', [$formId]);

        return array_map(static fn (array $row): array => ['email' => $row['email'], 'locale' => (string) $row['locale'], 'id' => (int) $row['id'], 'ipHash' => $row['ip_hash'], 'data' => (string) $row['data']], $rows);
    }

    protected function mails(): array
    {
        $mails = [];

        foreach ($this->mailLog()->getEvents()->getMessages() as $message) {
            if ($message instanceof Email) {
                $mails[] = [
                    'from' => $this->addresses($message->getFrom()),
                    'fromName' => $message->getFrom()[0]->getName(),
                    'to' => $this->addresses($message->getTo()),
                    'replyTo' => $this->addresses($message->getReplyTo()),
                    'subject' => (string) $message->getSubject(),
                    'html' => (string) $message->getHtmlBody(),
                    'text' => (string) $message->getTextBody(),
                ];
            }
        }

        return $mails;
    }

    protected function told(): array
    {
        return array_map(static fn (FormSubmitted $submitted): array => ['form' => $submitted->formCode, 'id' => $submitted->submissionId, 'locale' => $submitted->locale], $this->announced);
    }

    private function mailLog(): MessageLoggerListener
    {
        $log = self::getContainer()->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $log);

        return $log;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalFormRows::TABLE);
        $this->connection()->executeStatement('DELETE FROM cms_form_throttle');
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_map(static fn (Address $address): string => $address->getAddress(), array_values($addresses));
    }
}
