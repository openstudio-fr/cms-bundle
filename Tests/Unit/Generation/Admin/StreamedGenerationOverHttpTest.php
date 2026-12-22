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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A streamed generation behind a real web server, with the session of PHP. The command line sends nothing before the
 * end, so only a server shows a session read once the headers are gone: "Failed to start the session because headers
 * have already been sent".
 */
final class StreamedGenerationOverHttpTest extends TestCase
{
    private Process $server;

    private string $base;

    private string $sessions;

    protected function setUp(): void
    {
        $this->sessions = sys_get_temp_dir().'/cms-stream-'.bin2hex(random_bytes(6));
        mkdir($this->sessions);

        $socket = stream_socket_server('tcp://127.0.0.1:0', $code, $message) ?: throw new \RuntimeException($message);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $this->base = 'http://'.$address;
        $this->server = new Process([\PHP_BINARY, '-S', $address, __DIR__.'/streamed-generation.php'], null, [
            'STREAM_AUTOLOAD' => (string) \constant('PHPUNIT_COMPOSER_INSTALL'),
            'STREAM_SESSIONS' => $this->sessions,
        ]);
        $this->server->start();
        $this->waitForTheServer($address);
    }

    protected function tearDown(): void
    {
        $this->server->stop(2);
        array_map(unlink(...), glob($this->sessions.'/*') ?: []);
        rmdir($this->sessions);
    }

    public function testTheDocumentIsSavedByTheAdministratorAndTheLastEventIsSaidInTheirLanguage(): void
    {
        $output = $this->stream('saved');

        self::assertSame(['start', 'turn', 'done'], self::events($output), $output);
        self::assertStringContainsString('[fr] The document is written.', $output);
        self::assertStringContainsString('/screen?done=7', $output);
        self::assertSame('admin-7', file_get_contents($this->sessions.'/saved.saved'), 'What saves the document reads the administrator.');
    }

    public function testARefusalOfTheGeneratorEndsOnItsOutcome(): void
    {
        $output = $this->stream('refused');

        self::assertSame(['start', 'turn', 'error'], self::events($output), $output);
        self::assertStringContainsString('The model gave up.', $output);
    }

    public function testAnUnexpectedErrorIsSaidInTheLanguageOfTheAdministrator(): void
    {
        $output = $this->stream('broken');

        self::assertSame(['start', 'turn', 'error'], self::events($output), $output);
        self::assertStringContainsString('[fr] The generation stopped on an unexpected error.', $output);
        self::assertStringNotContainsString('secret detail', $output);
    }

    private function stream(string $end): string
    {
        return (string) file_get_contents($this->base.'/?end='.$end, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 20]]));
    }

    private function waitForTheServer(string $address): void
    {
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $connection = @stream_socket_client('tcp://'.$address, $code, $message, 1);

            if (false !== $connection) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        throw new \RuntimeException('The server did not start: '.$this->server->getErrorOutput());
    }

    /**
     * @return list<string>
     */
    private static function events(string $output): array
    {
        preg_match_all('/^event: (\w+)$/m', $output, $matches);

        return $matches[1];
    }
}
