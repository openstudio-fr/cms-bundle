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

namespace App\Tests\Front;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A form posted to a Symfony application through the whole HTTP cycle: the HTML post of `cms.form.submit` (a redirect back to
 * the form, the outcome in the session, drawn by the page on the way back) and its JSON form `cms.api.form`, every answer
 * with its status and headers. The site is French, then English.
 */
final class FormSubmitTest extends WebTestCase
{
    private const string CODE = 'contact-5g2';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testTheFormABlockDrawsPostsToTheRouteTheBundleDeclaresAndTheStampItCarriesIsHonoured(): void
    {
        $this->aForm();
        $page = $this->aPageHoldingTheForm();

        $crawler = $this->client->request('GET', '/p'.$page.'-fr');
        $form = $crawler->filterXpath('//form[contains(@class, "cms-form__form")]');

        self::assertCount(1, $form);
        self::assertSame('/cms-form/'.self::CODE, $form->attr('action'));
        self::assertSame('post', $form->attr('method'));
        $stamp = $crawler->filterXpath('//input[@name="form_stamp"]')->attr('value');
        self::assertNotEmpty($stamp);
        self::assertSame('', (string) $crawler->filterXpath('//input[@name="website"]')->attr('value'));

        // Nobody fills a form in under three seconds: the stamp the page gave is read as it was issued.
        sleep(AntiSpam::MINIMUM_SECONDS + 1);

        $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers($stamp), server: ['HTTP_REFERER' => 'http://localhost/p'.$page.'-fr']);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame('/p'.$page.'-fr#cms-form-'.self::CODE, $this->client->getResponse()->headers->get('Location'));
        self::assertSame(1, $this->kept());

        $back = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(1, $back->filterXpath('//p[contains(@class, "cms-form__sent")]'), 'The page tells the visitor their message went.');
        self::assertCount(0, $back->filterXpath('//form[contains(@class, "cms-form__form")]'));

        $again = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(0, $again->filterXpath('//p[contains(@class, "cms-form__sent")]'), 'Told once: a reload shows the form again.');
        self::assertCount(1, $again->filterXpath('//form[contains(@class, "cms-form__form")]'));
    }

    public function testAPageHoldingAFormIsNeverSharedWhateverTheCacheLifetimeAndAPageWithoutOneIs(): void
    {
        $settings = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $settings);
        $settings->set(CmsSettings::HTTP_CACHE_TTL, '600');

        $this->aForm();
        $withForm = $this->aPageHoldingTheForm();
        $this->client->request('GET', '/p'.$withForm.'-fr');
        $headers = $this->client->getResponse()->headers;

        self::assertTrue($headers->hasCacheControlDirective('no-store'), 'Cache-Control: '.$headers->get('Cache-Control'));
        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertFalse($headers->hasCacheControlDirective('s-maxage'));

        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $plain = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $connection->insert(DbalPageRows::TEXTS, ['id' => $plain, 'locale' => 'fr_FR', 'title' => 'Simple']);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $plain, 'locale' => 'fr_FR', 'published_html' => '<p>Texte</p>', 'published_at' => '2026-01-02 10:00:00']);
        $addresses->write($plain, 'fr_FR', 'p'.$plain.'-fr');

        $this->client->request('GET', '/p'.$plain.'-fr');
        $headers = $this->client->getResponse()->headers;

        self::assertSame('600', (string) $headers->getCacheControlDirective('s-maxage'), 'Cache-Control: '.$headers->get('Cache-Control'));
        self::assertTrue($headers->hasCacheControlDirective('public'));
    }

    public function testAFieldFilledInWronglyGoesBackToTheFormWithItsErrorAndWhatWasTyped(): void
    {
        $this->aForm();
        $page = $this->aPageHoldingTheForm();

        $this->client->request('POST', '/cms-form/'.self::CODE, [...$this->answers(), 'email' => 'not-an-address'], server: ['HTTP_REFERER' => 'http://localhost/p'.$page.'-fr']);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame('/p'.$page.'-fr#cms-form-'.self::CODE, $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->kept());

        $back = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(1, $back->filterXpath('//*[contains(@class, "cms-form__error-summary")]'));
        self::assertCount(1, $back->filterXpath('//*[contains(@class, "has-error")]'));
        self::assertSame('not-an-address', $back->filterXpath('//input[@name="email"]')->attr('value'));
        self::assertSame('Jeanne', $back->filterXpath('//input[@name="name"]')->attr('value'));
    }

    public function testTheMessageOfAFieldFilledInWronglyHasItsFrenchWordsInTheBundleCatalogue(): void
    {
        $translator = self::getContainer()->get('translator');

        self::assertSame('Ceci n’est pas une adresse e-mail.', $translator->trans('This is not an email address.', [], TranslationDomain::NAME, 'fr_FR'));
        self::assertSame('This is not an email address.', $translator->trans('This is not an email address.', [], TranslationDomain::NAME, 'en_US'));
    }

    public function testAFormClosedSinceItWasDrawnGoesBackToThePageWithTheReasonInTheLanguageOfTheVisitor(): void
    {
        $this->aForm();
        $page = $this->aPageHoldingTheForm();
        $this->connection()->update(DbalFormRows::TABLE, ['active' => 0], ['code' => self::CODE]);

        $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: ['HTTP_REFERER' => 'http://localhost/p'.$page.'-fr']);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertSame('/p'.$page.'-fr#cms-form-'.self::CODE, $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->kept());

        $back = $this->client->request('GET', '/p'.$page.'-fr');
        $refused = $back->filterXpath('//p[contains(@class, "cms-form__refused")]');
        self::assertCount(1, $refused);
        self::assertSame('Ce formulaire est fermé et n’accepte plus de messages.', trim($refused->text()));
    }

    public function testAnUnknownFormIsNotFoundAndARedirectNeverLeavesTheHost(): void
    {
        $this->aForm();

        $this->client->request('POST', '/cms-form/nothing-here', $this->answers());
        self::assertSame(404, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: ['HTTP_REFERER' => 'https://evil.example/phish']);
        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        self::assertStringStartsNotWith('https://evil.example', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertStringEndsWith('#cms-form-'.self::CODE, (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->request('GET', '/cms-form/'.self::CODE);
        self::assertSame(405, $this->client->getResponse()->getStatusCode());
    }

    public function testAJsonPostIsKeptMailedToTheRecipientAndAnswered201(): void
    {
        $id = $this->aForm(recipients: 'sales@example.test');

        $answer = $this->postJson($this->answers());

        self::assertSame(201, $this->client->getResponse()->getStatusCode());
        self::assertSame(['status' => 'sent', 'lead' => false], $answer);
        $this->assertTheHeadersOfTheApi();
        self::assertSame(1, $this->kept());
        $mails = array_values(array_filter($this->mailLog()->getEvents()->getMessages(), static fn (object $message): bool => $message instanceof Email));
        self::assertCount(1, $mails);
        self::assertSame(['sales@example.test'], array_map(static fn ($address): string => $address->getAddress(), $mails[0]->getTo()));
        self::assertSame(['jeanne@example.test'], array_map(static fn ($address): string => $address->getAddress(), $mails[0]->getReplyTo()));
        self::assertSame('Nouveau message depuis le site : Contactez-nous', $mails[0]->getSubject());
        self::assertNotNull($id);
    }

    public function testTheMailLinksToTheAnswerNowThatTheScreenOfTheAnswersExists(): void
    {
        $id = $this->aForm(recipients: 'sales@example.test');

        $this->postJson($this->answers());

        $kept = (int) $this->connection()->fetchOne('SELECT id FROM '.DbalSubmissionRows::TABLE);
        $mails = array_values(array_filter($this->mailLog()->getEvents()->getMessages(), static fn (object $message): bool => $message instanceof Email));
        self::assertCount(1, $mails);
        $link = \sprintf('/admin/cms/forms/%d/submissions#cms-submission-%d', $id, $kept);
        self::assertStringContainsString($link, (string) $mails[0]->getTextBody());
        self::assertStringContainsString($link, (string) $mails[0]->getHtmlBody());
        self::assertMatchesRegularExpression('#https?://[^/\s]+/admin/cms/forms/#', (string) $mails[0]->getTextBody(), 'The link is absolute: it is read in a mail client.');
    }

    public function testAFormEncodedPostIsReadLikeAJsonOne(): void
    {
        $this->aForm();

        $this->client->request('POST', '/api/cms/forms/'.self::CODE, $this->answers());

        self::assertSame(201, $this->client->getResponse()->getStatusCode());
        self::assertSame('application/json', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame(['status' => 'sent', 'lead' => false], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertSame(1, $this->kept());
    }

    public function testALeadIsToldOnlyWhenTheFormReportsOneAndTheAgreementWasGiven(): void
    {
        $this->aForm(leadEvent: true, consent: true);

        self::assertSame(['status' => 'sent', 'lead' => true], $this->postJson([...$this->answers(), 'contact_me' => '1']));
        self::assertSame(['status' => 'sent', 'lead' => false], $this->postJson($this->answers()));
    }

    public function testARobotIsToldWhatAPersonIsToldAndNothingIsKept(): void
    {
        $this->aForm(recipients: 'sales@example.test');

        $trapped = $this->postJson([...$this->answers(), AntiSpam::TRAP_FIELD => 'https://spam.example']);
        $this->assertTheHeadersOfTheApi();
        $stamped = $this->postJson($this->answers('1.forged.stamp'));
        $this->assertTheHeadersOfTheApi();

        self::assertSame(201, $this->client->getResponse()->getStatusCode());
        self::assertSame(['status' => 'sent', 'lead' => false], $trapped);
        self::assertSame(['status' => 'sent', 'lead' => false], $stamped);
        self::assertSame(0, $this->kept());
        self::assertSame([], $this->mailLog()->getEvents()->getMessages());
    }

    public function testAFieldFilledInWronglyIsRejectedWithItsErrorsAndWhatWasTyped(): void
    {
        $this->aForm();

        $answer = $this->postJson([...$this->answers(), 'email' => 'not-an-address', 'name' => '']);

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
        $this->assertTheHeadersOfTheApi();
        self::assertSame(['status', 'errors', 'entered'], array_keys($answer));
        self::assertSame('rejected', $answer['status']);
        self::assertSame(['name', 'email'], array_keys($answer['errors']));
        self::assertIsList($answer['errors']['email']);
        self::assertCount(1, $answer['errors']['email']);
        self::assertIsString($answer['errors']['email'][0]);
        self::assertSame('not-an-address', $answer['entered']['email']);
        self::assertSame('', $answer['entered']['name']);
        self::assertSame(0, $this->kept());
    }

    public function testAModuleCheckThatRefusesAnswers422WithItsMessageAndWhatWasTyped(): void
    {
        $this->aForm();
        $this->client->disableReboot();
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $refuse = static function (SubmissionCheckEvent $event): void {
            $event->refuse('Try again in a moment.');
        };
        $events->addListener(SubmissionCheckEvent::class, $refuse);

        try {
            $answer = $this->postJson($this->answers());
        } finally {
            $events->removeListener(SubmissionCheckEvent::class, $refuse);
        }

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
        $this->assertTheHeadersOfTheApi();
        self::assertSame(['status' => 'refused', 'message' => 'Try again in a moment.', 'entered' => ['name' => 'Jeanne', 'email' => 'jeanne@example.test', 'message' => 'I would like a quote']], $answer);
        self::assertSame(0, $this->kept());
    }

    public function testARobotAndAMessageSentWithAGoodStampAreToldTheSameThingOnTheWayBackAndALeadIsToldOnlyWithTheAgreement(): void
    {
        $this->aForm(leadEvent: true, consent: true);
        $page = $this->aPageHoldingTheForm();
        $referer = ['HTTP_REFERER' => 'http://localhost/p'.$page.'-fr'];

        $this->client->request('POST', '/cms-form/'.self::CODE, [...$this->answers(), AntiSpam::TRAP_FIELD => 'https://spam.example'], server: $referer);
        $robot = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(1, $robot->filterXpath('//p[contains(@class, "cms-form__sent")]'), 'A robot is told its message went.');
        self::assertCount(0, $robot->filterXpath('//p[contains(@class, "cms-form__refused")]'));
        self::assertStringNotContainsString('dataLayer', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->kept());

        $this->client->request('POST', '/cms-form/'.self::CODE, [...$this->answers(), 'contact_me' => '1'], server: $referer);
        $agreed = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(1, $agreed->filterXpath('//p[contains(@class, "cms-form__sent")]'));
        self::assertStringContainsString('generate_lead', (string) $this->client->getResponse()->getContent(), 'The lead is told with the agreement.');

        $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: $referer);
        $declined = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertCount(1, $declined->filterXpath('//p[contains(@class, "cms-form__sent")]'));
        self::assertStringNotContainsString('generate_lead', (string) $this->client->getResponse()->getContent(), 'No lead without the agreement.');
        self::assertSame(2, $this->kept());
    }

    public function testASenderOverTheLimitAndAMessageAModuleRefusesGoBackToTheFormWithTheirReason(): void
    {
        $this->aForm();
        $page = $this->aPageHoldingTheForm();
        $referer = ['HTTP_REFERER' => 'http://localhost/p'.$page.'-fr'];
        $this->client->disableReboot();
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);

        $refuse = static function (SubmissionCheckEvent $event): void {
            $event->refuse('Try again in a moment.');
        };
        $events->addListener(SubmissionCheckEvent::class, $refuse);

        try {
            $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: $referer);
        } finally {
            $events->removeListener(SubmissionCheckEvent::class, $refuse);
        }

        $refused = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertSame('Try again in a moment.', trim($refused->filterXpath('//p[contains(@class, "cms-form__refused")]')->text()));
        self::assertSame('jeanne@example.test', $refused->filterXpath('//input[@name="email"]')->attr('value'), 'What was typed comes back.');
        self::assertSame(0, $this->kept());

        for ($sent = 1; $sent <= 4; ++$sent) {
            $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: $referer);
        }

        $this->client->request('GET', '/p'.$page.'-fr');
        $this->client->request('POST', '/cms-form/'.self::CODE, $this->answers(), server: $referer);
        $throttled = $this->client->request('GET', '/p'.$page.'-fr');
        self::assertSame('Trop de messages ont été envoyés depuis ici. Réessayez dans 60 minutes.', trim($throttled->filterXpath('//p[contains(@class, "cms-form__refused")]')->text()));
        self::assertSame(4, $this->kept());
    }

    public function testTheTwoRoutesHaveTheirNamesAndAddresses(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);

        self::assertSame('/cms-form/contact', $router->generate('cms.form.submit', ['code' => 'contact']));
        self::assertSame('/api/cms/forms/contact', $router->generate('cms.api.form', ['code' => 'contact']));
    }

    public function testAFormWithNoFieldAnswersAnEmptyObjectNotAnEmptyListForWhatWasTyped(): void
    {
        $this->aForm(fields: false);
        $this->client->disableReboot();
        $events = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $refuse = static function (SubmissionCheckEvent $event): void {
            $event->refuse('No.');
        };
        $events->addListener(SubmissionCheckEvent::class, $refuse);

        try {
            $this->postJson([AntiSpam::TRAP_FIELD => '', AntiSpam::STAMP_FIELD => $this->answers()[AntiSpam::STAMP_FIELD]]);
        } finally {
            $events->removeListener(SubmissionCheckEvent::class, $refuse);
        }

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
        self::assertSame('{"status":"refused","message":"No.","entered":{}}', $this->client->getResponse()->getContent());
    }

    public function testAClosedFormAnswers410WithTheReasonInTheLanguageOfTheVisitor(): void
    {
        $this->aForm(active: false);

        $answer = $this->postJson($this->answers());

        self::assertSame(410, $this->client->getResponse()->getStatusCode());
        $this->assertTheHeadersOfTheApi();
        self::assertSame(['status' => 'closed', 'message' => 'Ce formulaire est fermé et n’accepte plus de messages.'], $answer);
        self::assertSame(0, $this->kept());
    }

    public function testASenderOverTheLimitAnswers429WithRetryAfterInSeconds(): void
    {
        $this->aForm();

        for ($sent = 1; $sent <= 4; ++$sent) {
            self::assertSame(201, $this->postJsonStatus($this->answers()), \sprintf('Message %d was refused.', $sent));
        }

        $answer = $this->postJson($this->answers());

        self::assertSame(429, $this->client->getResponse()->getStatusCode());
        $this->assertTheHeadersOfTheApi();
        self::assertSame(['status' => 'throttled', 'message' => 'Trop de messages ont été envoyés depuis ici. Réessayez dans 60 minutes.'], $answer);
        self::assertSame('3600', $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSame(4, $this->kept());
        self::assertSame(201, $this->postJsonStatus($this->answers(), '203.0.113.8'), 'Another sender is not held back.');
    }

    public function testAnUnknownFormAnswers404AndABodyThatIsNotAnObjectAnswers400(): void
    {
        $this->aForm();

        $this->client->request('POST', '/api/cms/forms/nothing-here', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($this->answers(), \JSON_THROW_ON_ERROR));
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame(['status' => 404], json_decode((string) $this->client->getResponse()->getContent(), true));
        $this->assertTheHeadersOfTheApi();

        foreach (['[1,2]', '"text"', '12', 'not json', 'null', '[]', ''] as $body) {
            $this->client->request('POST', '/api/cms/forms/'.self::CODE, server: ['CONTENT_TYPE' => 'application/json'], content: $body);

            self::assertSame(400, $this->client->getResponse()->getStatusCode(), 'Body: '.$body);
            self::assertSame(['status' => 400], json_decode((string) $this->client->getResponse()->getContent(), true));
            $this->assertTheHeadersOfTheApi();
        }

        self::assertSame(0, $this->kept());
    }

    public function testOnlyAPostIsAnswered(): void
    {
        $this->aForm();

        $this->client->request('GET', '/api/cms/forms/'.self::CODE);

        self::assertSame(405, $this->client->getResponse()->getStatusCode());
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, mixed>
     */
    private function postJson(array $input, string $ipAddress = '203.0.113.7'): array
    {
        $this->client->request('POST', '/api/cms/forms/'.self::CODE, server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ipAddress], content: json_encode($input, \JSON_THROW_ON_ERROR));

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $input
     */
    private function postJsonStatus(array $input, string $ipAddress = '203.0.113.7'): int
    {
        $this->postJson($input, $ipAddress);

        return $this->client->getResponse()->getStatusCode();
    }

    private function assertTheHeadersOfTheApi(): void
    {
        $headers = $this->client->getResponse()->headers;

        self::assertSame('application/json', $headers->get('Content-Type'));
        self::assertSame('noindex', $headers->get('X-Robots-Tag'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'), 'Cache-Control: '.$headers->get('Cache-Control'));
        self::assertNull($headers->get('Set-Cookie'));
    }

    /**
     * What a visitor sends: the stamp is one the form issued ten seconds ago, a new one for each post.
     *
     * @return array<string, string>
     */
    private function answers(?string $stamp = null): array
    {
        $antiSpam = self::getContainer()->get(AntiSpam::class);
        self::assertInstanceOf(AntiSpam::class, $antiSpam);

        return [
            'name' => 'Jeanne',
            'email' => 'jeanne@example.test',
            'message' => 'I would like a quote',
            AntiSpam::TRAP_FIELD => '',
            AntiSpam::STAMP_FIELD => $stamp ?? $antiSpam->stamp(self::CODE, new \DateTimeImmutable('-10 seconds')),
        ];
    }

    private function aForm(bool $active = true, string $recipients = '', bool $sendReceipt = false, bool $leadEvent = false, bool $consent = false, bool $fields = true): int
    {
        $rows = self::getContainer()->get(DbalFormRows::class);
        self::assertInstanceOf(FormRows::class, $rows);
        $id = $rows->addForm(
            new FormValues(self::CODE, $active, $recipients, true, 365, $sendReceipt, null, $leadEvent),
            ['fr_FR' => new FormTexts(title: 'Contactez-nous'), 'en_US' => new FormTexts(title: 'Contact us')],
        );
        $definitions = [[FieldType::Text->value, 'name', true, 'Nom', 'Name'], [FieldType::Email->value, 'email', true, 'Courriel', 'Email'], [FieldType::Textarea->value, 'message', true, 'Message', 'Message']];

        if ($consent) {
            $definitions[] = [FieldType::Consent->value, 'contact_me', false, 'Vous pouvez me contacter', 'You may contact me'];
        }

        foreach ($fields ? $definitions : [] as $position => [$type, $name, $required, $french, $english]) {
            $rows->addField($id, $position, new FieldValues($type, $name, $required), ['fr_FR' => new FieldTexts(label: $french), 'en_US' => new FieldTexts(label: $english)]);
        }

        return $id;
    }

    private function aPageHoldingTheForm(): int
    {
        $connection = $this->connection();
        $formId = (int) $connection->fetchOne('SELECT id FROM '.DbalFormRows::TABLE.' WHERE code = ?', [self::CODE]);
        $html = '<p>Avant</p><div data-cms-partial="cms-form" data-props="{&quot;form&quot;:'.$formId.'}"></div><p>Après</p>';
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        foreach (['fr_FR' => 'Contact', 'en_US' => 'Contact'] as $locale => $title) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => $locale, 'title' => $title]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => $locale, 'published_html' => $html, 'published_at' => '2026-01-02 10:00:00']);
            $addresses->write($page, $locale, 'p'.$page.'-'.strtolower(substr($locale, 0, 2)));
        }

        return $page;
    }

    private function kept(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalSubmissionRows::TABLE);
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
        foreach ([DbalFormRows::TABLE, 'cms_form_throttle', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
