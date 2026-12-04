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

namespace App\Tests\Ai;

use App\Ai\SimulatedPlatform;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformGateway;
use OpenStudio\CmsBundle\Symfony\Generation\DbalAiUsageLog;

/**
 * A kernel that runs the AI on the simulated platform (`DEMO_AI=mock`: a variant of the container of its own), with an
 * empty usage log. For a `KernelTestCase`.
 */
trait RunsOnTheSimulatedPlatform
{
    protected function startTheSimulatedPlatform(string $referenceFileJudge = ''): void
    {
        self::ensureKernelShutdown();
        $this->setTheReferenceFileJudge($referenceFileJudge);
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = 'mock';
        putenv('DEMO_AI=mock');
        self::bootKernel();
        $this->platform()->reset();
        $this->connection()->executeStatement('DELETE FROM `cms_ai_usage_log`');
    }

    protected function stopTheSimulatedPlatform(): void
    {
        $this->connection()->executeStatement('DELETE FROM `cms_ai_usage_log`');
        unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI']);
        putenv('DEMO_AI');
        $this->setTheReferenceFileJudge('');
    }

    /**
     * `reference_file_judge` of the application, through `DEMO_REFERENCE_FILE_JUDGE` (a variant of the container of
     * its own); empty for the default.
     */
    private function setTheReferenceFileJudge(string $mode): void
    {
        if ('' === $mode) {
            unset($_SERVER['DEMO_REFERENCE_FILE_JUDGE'], $_ENV['DEMO_REFERENCE_FILE_JUDGE']);
            putenv('DEMO_REFERENCE_FILE_JUDGE');

            return;
        }

        $_SERVER['DEMO_REFERENCE_FILE_JUDGE'] = $_ENV['DEMO_REFERENCE_FILE_JUDGE'] = $mode;
        putenv('DEMO_REFERENCE_FILE_JUDGE='.$mode);
    }

    protected function platform(): SimulatedPlatform
    {
        $platform = self::getContainer()->get(SimulatedPlatform::class);
        self::assertInstanceOf(SimulatedPlatform::class, $platform);

        return $platform;
    }

    /**
     * The gateway on the platform as the container wires it, without the judge of joined files the core is given in
     * front of it (lot 7B2): what the tests of the gateway and its contract play.
     */
    protected function wiredGateway(): Gateway
    {
        $gateway = self::getContainer()->get('test.'.PlatformGateway::class);
        self::assertInstanceOf(PlatformGateway::class, $gateway);

        return $gateway;
    }

    /**
     * The gateway the core is given: the judge of joined files in front of the platform.
     */
    protected function coreGateway(): Gateway
    {
        $gateway = self::getContainer()->get('test.'.Gateway::class);
        self::assertInstanceOf(Gateway::class, $gateway);

        return $gateway;
    }

    protected function log(): DbalAiUsageLog
    {
        $log = self::getContainer()->get('test.'.DbalAiUsageLog::class);
        self::assertInstanceOf(DbalAiUsageLog::class, $log);

        return $log;
    }

    protected function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
