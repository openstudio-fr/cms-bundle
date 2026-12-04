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

use App\Ai\AnthropicPlatformFactory;
use App\Tests\Support\RecordingLogger;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayMessage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRequest;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use OpenStudio\CmsBundle\Symfony\Ai\PlatformRequest;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Platform;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * The variant of the demonstration host that runs the AI at a real provider (`DEMO_AI=anthropic`), with no call to the
 * network: the key (a made-up one here) is read from the environment variable and nowhere else, the models are the ones of
 * the ranges, and without the key the host has no generator. The environment of the process may hold a real key: every
 * test sets its own, or none, and puts the original back.
 */
final class AnthropicVariantTest extends KernelTestCase
{
    private const string MADE_UP_KEY = 'sk-made-up-key-for-the-tests-only';

    /** @var array<string, string|null> */
    private array $saved = [];

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->saved = [
            'server' => $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE] ?? null,
            'env' => $_ENV[AnthropicPlatformFactory::KEY_VARIABLE] ?? null,
            'process' => false === ($value = getenv(AnthropicPlatformFactory::KEY_VARIABLE)) ? null : $value,
            'ai' => $_SERVER['DEMO_AI'] ?? null,
        ];
        $_SERVER['DEMO_AI'] = $_ENV['DEMO_AI'] = 'anthropic';
        putenv('DEMO_AI=anthropic');
        RecordingLogger::$lines = [];
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        $this->setKey($this->saved['process']);
        null === $this->saved['server'] ? $this->unsetServer() : $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE] = $this->saved['server'];
        null === $this->saved['env'] ? $this->unsetEnv() : $_ENV[AnthropicPlatformFactory::KEY_VARIABLE] = $this->saved['env'];
        unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI']);
        putenv('DEMO_AI');
        RecordingLogger::$lines = [];

        parent::tearDown();
    }

    public function testTheModelsAreTheOnesOfTheThreeRangesAndTheEffortIsAnthropics(): void
    {
        $this->setKey(self::MADE_UP_KEY);
        self::bootKernel();
        $configuration = self::getContainer()->get('test.'.AiConfiguration::class);
        self::assertInstanceOf(AiConfiguration::class, $configuration);

        $models = [];

        foreach (GeneratorUsages::all() as $usage) {
            $models[AiConfiguration::rangeOf($usage->tier)] = $configuration->modelFor($usage);
        }

        ksort($models);
        self::assertSame(['advanced' => 'claude-opus-5-5', 'fast' => 'claude-haiku-5-5', 'standard' => 'claude-sonnet-5-5'], $models);
        self::assertSame(AiConfiguration::EFFORT_ANTHROPIC, $configuration->effort);
    }

    public function testTheKeyIsReadFromTheEnvironmentAtTheCallAndSentAsTheHeaderOfTheProvider(): void
    {
        $this->setKey(self::MADE_UP_KEY);
        $sent = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = ['method' => $method, 'url' => $url, 'headers' => $options['headers'], 'body' => json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR)];

            return new MockResponse('{}');
        });
        $platform = AnthropicPlatformFactory::create($client);
        self::assertInstanceOf(Platform::class, $platform);

        $request = new GatewayRequest(GeneratorUsages::TEXT, [GatewayMessage::user('x')], effort: 'high');
        $options = PlatformRequest::of($request, false, AiConfiguration::EFFORT_ANTHROPIC)->options;
        try {
            $platform->invoke('claude-sonnet-5-5', new MessageBag(Message::ofUser('x')), $options)->getResult();
        } catch (\Throwable) {
            // The body of the made-up answer is not a message: what was sent is what is read.
        }

        self::assertSame('POST', $sent['method']);
        self::assertSame('https://api.anthropic.com/v1/messages', $sent['url']);
        self::assertContains('x-api-key: '.self::MADE_UP_KEY, $sent['headers']);
        self::assertSame('claude-sonnet-5-5', $sent['body']['model']);
        self::assertSame('high', $sent['body']['output_config']['effort']);
    }

    public function testTheKeyIsInNoFileOfTheCompiledContainer(): void
    {
        $this->setKey(self::MADE_UP_KEY);
        $kernel = self::bootKernel();
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($kernel->getCacheDir(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), self::MADE_UP_KEY)) {
                $found[] = $file->getFilename();
            }
        }

        self::assertSame([], $found, 'The key is read when the platform is made, never written in the cache.');
        self::assertInstanceOf(Platform::class, self::getContainer()->get(AnthropicPlatformFactory::class));
        self::assertSame([], array_filter(RecordingLogger::$lines, static fn (array $line): bool => str_contains(json_encode($line) ?: '', self::MADE_UP_KEY)), 'Nor in the log.');
    }

    public function testWithoutTheKeyTheHostStartsWithoutTheGeneratorAndTheLogSaysWhy(): void
    {
        $this->setKey(null);
        self::bootKernel();

        $warnings = array_values(array_filter(RecordingLogger::$lines, static fn (array $line): bool => 'warning' === $line['level'] && str_contains($line['message'], 'DEMO_AI=anthropic')));
        self::assertNotSame([], $warnings, 'The log says why there is no generator.');
        self::assertStringContainsString('ANTHROPIC_API_KEY is not set', $warnings[0]['message']);

        $availability = self::getContainer()->get('test.'.GeneratorAvailability::class);
        self::assertInstanceOf(GeneratorAvailability::class, $availability);
        self::assertFalse($availability->isAvailable(GeneratorUsages::PAGE_GENERATION), 'Same answer as without DEMO_AI.');

        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $this->expectException(RouteNotFoundException::class);
        $router->generate('admin.cms.pages.content.generate', ['id' => 1]);
    }

    public function testAnEmptyKeyIsNoKey(): void
    {
        $this->setKey('   ');

        self::assertFalse(AnthropicPlatformFactory::hasKey());
    }

    public function testTheKeyIsReadWhateverWayTheEnvironmentGivesIt(): void
    {
        // `variables_order` without `E`: only `getenv()` knows it.
        $this->setKey(self::MADE_UP_KEY);
        $this->unsetServer();
        $this->unsetEnv();

        self::assertTrue(AnthropicPlatformFactory::hasKey());

        $this->setKey(null);
        $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE] = self::MADE_UP_KEY;

        self::assertTrue(AnthropicPlatformFactory::hasKey(), 'The variable of the server.');
    }

    private function setKey(?string $key): void
    {
        $this->unsetServer();
        $this->unsetEnv();

        if (null === $key) {
            putenv(AnthropicPlatformFactory::KEY_VARIABLE);
        } else {
            putenv(AnthropicPlatformFactory::KEY_VARIABLE.'='.$key);
        }
    }

    private function unsetServer(): void
    {
        unset($_SERVER[AnthropicPlatformFactory::KEY_VARIABLE]);
    }

    private function unsetEnv(): void
    {
        unset($_ENV[AnthropicPlatformFactory::KEY_VARIABLE]);
    }
}
