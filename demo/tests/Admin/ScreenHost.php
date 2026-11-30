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

namespace App\Tests\Admin;

use App\Tests\Support\RecordingLogger;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * What the screen contracts ask of the Symfony host: an administrator signed in on the kernel browser, the answers
 * read back, the access cut down to one right, the activity log read from the logger of the tests.
 */
trait ScreenHost
{
    private KernelBrowser $client;

    private function startScreenHost(): void
    {
        $this->client = self::createClient();
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
    }

    protected function openScreen(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url.' answers '.$this->client->getResponse()->getStatusCode().': '.substr(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $this->client->getResponse()->getContent()))), 0, 400));

        return $crawler;
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        $this->client->request($method, $url, $parameters, [], [] === $server ? ['HTTP_SEC_FETCH_SITE' => 'same-origin'] : $server);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function lastHeader(string $name): string
    {
        return (string) $this->client->getResponse()->headers->get($name);
    }

    protected function signInWithAccess(string $resource, AccessLevel $access): void
    {
        // The users of the kernel of the demonstration: one right each, the access of the provider is what a request reads.
        $name = ['admin.cms.form' => 'viewer-forms', 'admin.cms.form.answers' => 'viewer-answers', 'admin.cms.settings' => 'viewer-settings'][$resource] ?? throw new \LogicException('No user of the demonstration holds only '.$resource.'.');
        self::assertSame(AccessLevel::View, $access);

        $this->client->loginUser(new InMemoryUser($name, 'viewer', [CmsAttributes::role(CmsAttributes::of($resource, $access))]), 'main');
    }

    protected function twoLocales(): array
    {
        return ['fr_FR', 'en_US'];
    }

    protected function beginActivityLog(): void
    {
        RecordingLogger::$lines = [];
    }

    protected function activityLogged(): array
    {
        $entries = [];

        foreach (RecordingLogger::$lines as $line) {
            if (isset($line['context']['action'])) {
                $entries[] = ['action' => (string) $line['context']['action'], 'message' => $line['message'], 'resource' => (string) $line['context']['resource']];
            }
        }

        return $entries;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertIsObject($service);

        return $service;
    }
}
