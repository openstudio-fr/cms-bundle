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
use App\Kernel;
use PHPUnit\Framework\TestCase;

/**
 * Each value of `DEMO_AI` is a container of its own (the cache of the kernel is keyed by it), and the key of the real
 * provider being there or not is another: a test of one variant never runs on the configuration of another.
 */
final class KernelVariantsTest extends TestCase
{
    public function testEveryVariantOfTheAiHasItsOwnCacheDirectory(): void
    {
        $saved = ['ai' => $_SERVER['DEMO_AI'] ?? null, 'key' => getenv(AnthropicPlatformFactory::KEY_VARIABLE), 'server' => $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE] ?? null, 'env' => $_ENV[AnthropicPlatformFactory::KEY_VARIABLE] ?? null];
        $directories = [];

        try {
            foreach ([['', null], ['mock', null], ['mock-no-page', null], ['demo', null], ['anthropic', null], ['anthropic', 'a-made-up-key']] as [$variant, $key]) {
                unset($_SERVER['DEMO_AI'], $_ENV['DEMO_AI'], $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE], $_ENV[AnthropicPlatformFactory::KEY_VARIABLE]);
                putenv('DEMO_AI='.$variant);
                putenv(null === $key ? AnthropicPlatformFactory::KEY_VARIABLE : AnthropicPlatformFactory::KEY_VARIABLE.'='.$key);
                $directories[$variant.'|'.($key ?? 'no key')] = (new Kernel('test', true))->getCacheDir();
            }
        } finally {
            putenv(null === $saved['ai'] ? 'DEMO_AI' : 'DEMO_AI='.$saved['ai']);
            false === $saved['key'] ? putenv(AnthropicPlatformFactory::KEY_VARIABLE) : putenv(AnthropicPlatformFactory::KEY_VARIABLE.'='.$saved['key']);
            null === $saved['server'] ?: $_SERVER[AnthropicPlatformFactory::KEY_VARIABLE] = $saved['server'];
            null === $saved['env'] ?: $_ENV[AnthropicPlatformFactory::KEY_VARIABLE] = $saved['env'];
            null === $saved['ai'] ?: $_SERVER['DEMO_AI'] = $saved['ai'];
        }

        self::assertCount(6, array_unique($directories), json_encode($directories) ?: '');
    }
}
