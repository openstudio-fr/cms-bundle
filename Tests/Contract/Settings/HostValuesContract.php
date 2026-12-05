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

namespace OpenStudio\CmsBundle\Tests\Contract\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;

/**
 * The contract of the values the product reads of its host, written once and
 * run with each adapter: a test case of the adapter sets the values as its
 * host does, and leaves unset those it is not given.
 */
trait HostValuesContract
{
    /**
     * The values of a host set as given; a key left out is one the host never set.
     *
     * @param array{siteName?: string, siteDescription?: string, senderAddress?: string, siteUrl?: string, senderRateLimitActive?: bool, senderAttempts?: int, senderMinutes?: int} $values
     */
    abstract protected function hostWith(array $values): HostValues;

    public function testEachValueReadsAsTheHostSetsIt(): void
    {
        $host = $this->hostWith([
            'siteName' => 'Atelier Lune',
            'siteDescription' => 'Céramiques tournées à la main',
            'senderAddress' => 'contact@atelier-lune.example',
            'siteUrl' => 'https://www.atelier-lune.example',
        ]);

        self::assertSame('Atelier Lune', $host->siteName());
        self::assertSame('Céramiques tournées à la main', $host->siteDescription());
        self::assertSame('contact@atelier-lune.example', $host->senderAddress());
        self::assertSame('https://www.atelier-lune.example', $host->siteUrl());
    }

    public function testValuesTheHostNeverSetReadEmpty(): void
    {
        $host = $this->hostWith([]);

        self::assertSame('', $host->siteName());
        self::assertSame('', $host->siteDescription());
        self::assertSame('', $host->senderAddress(), 'No sender: no mail goes.');
        self::assertSame('', $host->siteUrl(), 'No address: no request is made up.');
    }

    public function testTheRateLimitIsOnAtSixMessagesAnHourByDefault(): void
    {
        $limit = $this->hostWith([])->senderRateLimit();

        self::assertTrue($limit->active);
        self::assertSame(SenderRateLimit::DEFAULT_ATTEMPTS, $limit->attempts);
        self::assertSame(SenderRateLimit::DEFAULT_MINUTES, $limit->minutes);
        self::assertSame([6, 60], [$limit->attempts, $limit->minutes]);
    }

    public function testTheRateLimitReadsAsTheHostSetsIt(): void
    {
        $limit = $this->hostWith(['senderRateLimitActive' => false, 'senderAttempts' => 3, 'senderMinutes' => 15])->senderRateLimit();

        self::assertFalse($limit->active);
        self::assertSame(3, $limit->attempts);
        self::assertSame(15, $limit->minutes);
    }

    public function testACountBelowOneReadsOne(): void
    {
        $limit = $this->hostWith(['senderAttempts' => 0, 'senderMinutes' => -5])->senderRateLimit();

        self::assertSame(1, $limit->attempts);
        self::assertSame(1, $limit->minutes);
    }
}
