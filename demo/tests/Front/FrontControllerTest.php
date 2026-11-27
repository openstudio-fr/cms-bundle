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
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Process\Process;

/**
 * The front controller of the demonstration host, `public/index.php`, played by a real HTTP server: the way a browser reaches
 * the site (`php -S … -t public public/index.php`, the front controller given as the router script, since the built-in server
 * answers a missing file with an extension such as `.css` by a 404 of its own). The kernel is the one of the tests, on the
 * database of the tests.
 */
final class FrontControllerTest extends WebTestCase
{
    private const string TITLE = 'Served by a front controller';

    private const string SITE_URL = 'http://front-controller.example';

    private ?Process $server = null;

    private string $address = '';

    protected function tearDown(): void
    {
        $this->server?->stop(2);
        $this->clean();

        parent::tearDown();
    }

    public function testAStoredPageIsServedByTheFrontControllerAndItsStylesheetAnswersAsCss(): void
    {
        $this->aPage();
        $base = $this->serve(['DEMO_SITE_URL' => self::SITE_URL]);

        [$status, $headers, $body] = $this->get($base.'/'.$this->address);

        self::assertSame(200, $status);
        self::assertStringContainsString('text/html', $headers['content-type'] ?? '');
        self::assertStringContainsString('<h1 class="cms-page__title">'.self::TITLE.'</h1>', $body);
        self::assertStringContainsString('<p>Body of the page</p>', $body);
        self::assertStringContainsString('<link rel="canonical" href="'.self::SITE_URL.'/'.$this->address.'">', $body, 'The address of the site is the one the server was given.');

        self::assertSame(1, preg_match('#<link rel="stylesheet" href="(/cms/blocks\.css\?v=[0-9a-f]+)">#', $body, $link), 'The page links the sheet of the blocks.');
        [$sheetStatus, $sheetHeaders] = $this->get($base.$link[1]);
        self::assertSame(200, $sheetStatus);
        self::assertStringStartsWith('text/css', $sheetHeaders['content-type'] ?? '');
    }

    public function testAnUnknownAddressIsTheNotFoundOfTheKernel(): void
    {
        $base = $this->serve();

        [$status, , $body] = $this->get($base.'/nobody-lives-here');
        self::assertSame(404, $status);
        self::assertStringContainsString('NotFoundHttpException', $body, 'In debug the error page of the kernel says what happened.');
    }

    public function testTheConsoleListsItsCommandsOnceTheWebRootOfTheImageFiltersExists(): void
    {
        $console = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/bin/console', 'list', '--env=test', '--no-interaction'], null, ['APP_ENV' => 'test']);
        $console->run();
        self::assertSame(0, $console->getExitCode(), $console->getErrorOutput().$console->getOutput());
        self::assertStringContainsString('lint:container', $console->getOutput(), 'The console lists its commands.');
    }

    public function testTheDebugFlagOfTheEnvironmentTurnsTheErrorPageOfTheKernelIntoAPlainOne(): void
    {
        $base = $this->serve(['APP_DEBUG' => '0']);

        [$status, , $body] = $this->get($base.'/nobody-lives-here');

        self::assertSame(404, $status);
        self::assertStringNotContainsString('NotFoundHttpException', $body);
    }

    /**
     * @param array<string, string> $environment more variables for the server
     */
    private function serve(array $environment = []): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $code, $message) ?: throw new \RuntimeException($message);
        $port = (int) parse_url('tcp://'.stream_socket_get_name($socket, false), \PHP_URL_PORT);
        fclose($socket);

        $public = \dirname(__DIR__, 2).'/public';
        $this->server = new Process([\PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $public, $public.'/index.php'], $public, [
            'APP_ENV' => 'test',
            'DATABASE_URL' => (string) getenv('DATABASE_URL'),
            ...$environment,
        ]);
        $this->server->start();

        for ($attempt = 0; $attempt < 100; ++$attempt) {
            if (false !== @fsockopen('127.0.0.1', $port)) {
                return 'http://127.0.0.1:'.$port;
            }

            usleep(50_000);
        }

        throw new \RuntimeException('The server did not start: '.$this->server->getErrorOutput());
    }

    /**
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    private function get(string $url): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 60]]);
        $body = (string) file_get_contents($url, false, $context);
        $status = 0;
        $headers = [];

        foreach ($http_response_header ?? [] as $line) {
            if (1 === preg_match('#^HTTP/\S+ (\d{3})#', $line, $match)) {
                $status = (int) $match[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
        }

        return [$status, $headers, $body];
    }

    private function aPage(): void
    {
        self::createClient();
        $this->clean();
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'title_band' => 1]);
        $page = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $this->address = 'front-controller-'.$page;
        $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => 'en_US', 'title' => self::TITLE]);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => 'en_US', 'published_html' => '<p>Body of the page</p>', 'published_at' => '2026-01-02 10:00:00']);
        $addresses->write($page, 'en_US', $this->address);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        if (null === static::$kernel) {
            return;
        }

        foreach ([DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
