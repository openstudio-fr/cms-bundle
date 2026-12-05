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

namespace OpenStudio\CmsBundle\Tests\Unit\Http;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Http\ActivityLogContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryActivityLog;

final class InMemoryActivityLogTest extends TestCase
{
    use ActivityLogContract;

    private InMemoryActivityLog $log;

    protected function setUp(): void
    {
        $this->log = new InMemoryActivityLog();
    }

    protected function activityLog(): ActivityLog
    {
        return $this->log;
    }

    protected function inARequest(): void
    {
        $this->log->inRequest = true;
    }

    protected function outsideARequest(): void
    {
        $this->log->inRequest = false;
    }

    protected function recorded(): array
    {
        return $this->log->entries;
    }

    protected function administratorSignedIn(): string
    {
        return InMemoryActivityLog::ADMINISTRATOR;
    }
}
