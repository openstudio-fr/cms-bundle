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

namespace App\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * The logger of the application in the test environment: it keeps what it is given, for a test to read.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public static array $lines = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        self::$lines[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }
}
