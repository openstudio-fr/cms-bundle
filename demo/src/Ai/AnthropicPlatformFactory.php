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

namespace App\Ai;

use Symfony\AI\Platform\Bridge\Anthropic\Factory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The platform of the demonstration host when it runs the AI at a real provider (`DEMO_AI=anthropic`): the bridge of
 * `symfony/ai-anthropic-platform`, on the key of the environment variable `ANTHROPIC_API_KEY`.
 *
 * The key is read when the platform is made, by the factory of the container, never when the container is built: it is
 * written in no file, no cache and no log. `getenv()` last, as for every setting of the host: with a `variables_order`
 * without `E` the built-in server fills neither `$_SERVER` nor `$_ENV`.
 */
final class AnthropicPlatformFactory
{
    public const string KEY_VARIABLE = 'ANTHROPIC_API_KEY';

    /** Whether the environment gives a key (the key itself is never handed out of this class). */
    public static function hasKey(): bool
    {
        return '' !== self::key();
    }

    public static function create(?HttpClientInterface $httpClient = null): PlatformInterface
    {
        return Factory::createPlatform(self::key(), $httpClient);
    }

    private static function key(): string
    {
        return trim((string) ($_SERVER[self::KEY_VARIABLE] ?? $_ENV[self::KEY_VARIABLE] ?? (false === ($value = getenv(self::KEY_VARIABLE)) ? '' : $value)));
    }
}
