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

namespace App\Tests\Http;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Http\PsrActivityLog;
use OpenStudio\CmsBundle\Tests\Contract\Http\ActivityLogContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The activity log on a Symfony host: an entry of the PSR-3 logger at the `info` level, the context holding the
 * action, the resource, the object, the administrator and the path.
 */
final class PsrActivityLogTest extends TestCase
{
    use ActivityLogContract;

    private RequestStack $requests;

    private AbstractLogger $logger;

    /** @var list<array{level: mixed, message: string, context: array<string, mixed>}> */
    private array $lines = [];

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
        $this->lines = [];
        $lines = &$this->lines;
        $this->logger = new class($lines) extends AbstractLogger {
            /**
             * @param list<array{level: mixed, message: string, context: array<string, mixed>}> $lines
             */
            public function __construct(private array &$lines)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->lines[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    public function testTheEntryIsAnInfoLineThatNamesTheRequestPath(): void
    {
        $this->inARequest();

        $this->activityLog()->record('DELETE', 9, 'Tag deleted', CmsResources::PAGE);

        self::assertSame('info', $this->lines[0]['level']);
        self::assertSame('/admin/cms/tags', $this->lines[0]['context']['path']);
    }

    protected function activityLog(): ActivityLog
    {
        return new PsrActivityLog($this->logger, $this->requests, new InMemoryAdministratorAccess(42, [CmsResources::PAGE => [AccessLevel::View]]));
    }

    protected function inARequest(): void
    {
        $this->requests->push(Request::create('/admin/cms/tags'));
    }

    protected function outsideARequest(): void
    {
        while (null !== $this->requests->pop()) {
            // Nothing is being served.
        }
    }

    protected function recorded(): array
    {
        return array_map(static fn (array $line): array => [
            'action' => (string) $line['context']['action'],
            'resource' => (string) $line['context']['resource'],
            'objectId' => (int) $line['context']['object_id'],
            'message' => $line['message'],
            'administrator' => (string) $line['context']['administrator_id'],
        ], $this->lines);
    }

    protected function administratorSignedIn(): string
    {
        return '42';
    }
}
