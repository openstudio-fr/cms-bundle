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
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\FormCatalog;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcome;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use OpenStudio\CmsBundle\Form\Mail\MailDelivery;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\SubmissionMailer;
use OpenStudio\CmsBundle\Form\SubmissionRateLimiter;
use OpenStudio\CmsBundle\Form\SubmissionStore;
use OpenStudio\CmsBundle\Form\SubmissionValidator;
use OpenStudio\CmsBundle\Form\VisitorFingerprint;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Symfony\Form\EventSubmissionAnnouncer;
use OpenStudio\CmsBundle\Symfony\Form\SymfonyMailDelivery;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A Symfony application with no mailer (no `symfony/mailer`, or no transport configured): a form still works. The message
 * is kept and the visitor told as usual, each mail is skipped and said once in the log.
 */
final class WithoutMailerTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testTheDeliveryIsWiredWithNoMailerWhenTheApplicationHasNone(): void
    {
        $container = new ContainerBuilder();
        $container->register(LoggerInterface::class, LineLogger::class)->setPublic(true);
        $container->autowire(SymfonyMailDelivery::class)->setPublic(true);
        $container->compile();

        $logger = $container->get(LoggerInterface::class);
        self::assertInstanceOf(LineLogger::class, $logger);
        $delivery = $container->get(SymfonyMailDelivery::class);
        self::assertInstanceOf(SymfonyMailDelivery::class, $delivery);
        $delivery->deliver(['cms@demo.example' => 'Demo'], ['sales@example.test' => ''], 'A subject', '<p>Body</p>', 'Body', []);

        self::assertCount(1, $logger->lines);
        self::assertStringContainsString('no mailer', $logger->lines[0]);
        self::assertStringContainsString('A subject', $logger->lines[0]);
    }

    public function testAMessageIsKeptAndToldSentAndEachMailIsSkippedWithAWordInTheLog(): void
    {
        $logger = new LineLogger();

        [$outcome, $formId] = $this->post(new SymfonyMailDelivery($logger, null), $logger);

        self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalSubmissionRows::TABLE.' WHERE form_id = ?', [$formId]));
        $skipped = array_values(array_filter($logger->lines, static fn (string $line): bool => str_contains($line, 'no mailer')));
        self::assertCount(2, $skipped, 'One word for the mail of the recipients and one for the copy to the person.');
        self::assertStringContainsString('Nouveau message', $skipped[0]);
    }

    public function testAMailerThatFailsLosesNoMessageAndIsSaidInTheLog(): void
    {
        $logger = new LineLogger();
        $failing = new class implements MailDelivery {
            public function deliver(array $from, array $to, string $subject, string $htmlBody, string $textBody, array $replyTo): void
            {
                throw new \RuntimeException('Transport down.');
            }
        };

        [$outcome, $formId] = $this->post($failing, $logger);

        self::assertSame(SubmissionOutcomeKind::Sent, $outcome->kind);
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalSubmissionRows::TABLE.' WHERE form_id = ?', [$formId]));
        $said = array_values(array_filter($logger->lines, static fn (string $line): bool => str_contains($line, 'could not be emailed: Transport down.')));
        self::assertCount(2, $said);
    }

    public function testARobotAndAReplayAreDroppedWithAWordInTheLog(): void
    {
        $logger = new LineLogger();
        $delivery = new SymfonyMailDelivery($logger, null);

        [$first] = $this->post($delivery, $logger, [AntiSpam::TRAP_FIELD => 'https://spam.example']);
        $robotLines = array_values(array_filter($logger->lines, static fn (string $line): bool => str_contains($line, 'was dropped as automated.')));

        self::assertSame(SubmissionOutcomeKind::Dropped, $first->kind);
        self::assertCount(1, $robotLines);
        self::assertStringContainsString('"without-mailer"', $robotLines[0] ?? '');
    }

    /**
     * Posts a form with a recipient and a copy, through a chain of services whose mail delivery is the one given.
     *
     * @param array<string, string> $given fields sent over the usual ones
     *
     * @return array{SubmissionOutcome, int}
     */
    private function post(MailDelivery $delivery, LineLogger $logger, array $given = []): array
    {
        $rows = self::getContainer()->get(DbalFormRows::class);
        self::assertInstanceOf(DbalFormRows::class, $rows);
        $id = $rows->addForm(
            new FormValues('without-mailer', true, 'sales@example.test', true, 365, true, null, false),
            ['en_US' => new FormTexts(title: 'Contact'), 'fr_FR' => new FormTexts(title: 'Contactez-nous')],
        );

        foreach ([[FieldType::Email->value, 'email'], [FieldType::Textarea->value, 'message']] as $position => [$type, $name]) {
            $rows->addField($id, $position, new FieldValues($type, $name, true), ['en_US' => new FieldTexts(label: ucfirst($name)), 'fr_FR' => new FieldTexts(label: ucfirst($name))]);
        }

        $rateLimiter = $this->service(SubmissionRateLimiter::class);
        $submissions = self::getContainer()->get(DbalSubmissionRows::class);
        self::assertInstanceOf(SubmissionRows::class, $submissions);
        $events = $this->service('event_dispatcher', EventDispatcherInterface::class);
        $store = new SubmissionStore(
            new SubmissionMailer(
                $this->service(HostValues::class),
                $delivery,
                $this->service(TranslatorInterface::class),
                $logger,
                $this->service('router', UrlGeneratorInterface::class),
            ),
            $this->service(VisitorFingerprint::class),
            $rateLimiter,
            $submissions,
            new EventSubmissionAnnouncer($events, $logger),
        );
        $submission = new FormSubmission(
            $this->service(FormCatalog::class),
            $this->service(SubmissionValidator::class),
            $store,
            $rateLimiter,
            $this->service(AntiSpam::class),
            $this->service(Languages::class),
            $this->service(TranslatorInterface::class),
            $logger,
            $events,
        );
        $input = [...[
            'email' => 'jeanne@example.test',
            'message' => 'Hello',
            AntiSpam::TRAP_FIELD => '',
            AntiSpam::STAMP_FIELD => $this->service(AntiSpam::class)->stamp('without-mailer', new \DateTimeImmutable('-10 seconds')),
        ], ...$given];

        return [$submission->submit(Request::create('/cms-form/without-mailer', 'POST', $input), 'without-mailer', $input), $id];
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|string $id
     * @param class-string<T>|null   $type
     *
     * @return T
     */
    private function service(string $id, ?string $type = null): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($type ?? $id, $service);

        return $service;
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
}
