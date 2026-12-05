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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Symfony\Ai\AiConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `openstudio_cms.ai`: what the host may write, what it defaults to, and what is refused.
 */
final class AiConfigurationTest extends TestCase
{
    public function testTheKeysGiveTheirValues(): void
    {
        $configuration = AiConfiguration::fromArray([
            'platform' => 'app.ai_platform',
            'models' => ['fast' => 'small', 'standard' => 'medium', 'advanced' => 'large'],
            'usages' => [GeneratorUsages::TEXT => 'custom'],
            'prompt_retention_days' => 7,
            'effort' => 'anthropic',
        ]);

        self::assertSame('app.ai_platform', $configuration->platform);
        self::assertSame(7, $configuration->promptRetentionDays);
        self::assertSame('anthropic', $configuration->effort);
        self::assertSame('small', $configuration->modelFor(GeneratorUsages::get(GeneratorUsages::GUARDRAIL_REFERENCE)));
        self::assertSame('medium', $configuration->modelFor(GeneratorUsages::get(GeneratorUsages::PAGE_TRANSLATION)));
        self::assertSame('large', $configuration->modelFor(GeneratorUsages::get(GeneratorUsages::COMPONENT)));
        self::assertSame('custom', $configuration->modelFor(GeneratorUsages::get(GeneratorUsages::TEXT)), 'The model of the usage comes before the one of its range.');
    }

    public function testOnlyThePlatformIsRequiredAndTheRestDefaults(): void
    {
        $configuration = AiConfiguration::fromArray(['platform' => 'app.ai_platform']);

        self::assertSame([], $configuration->models);
        self::assertSame([], $configuration->usages);
        self::assertSame(30, $configuration->promptRetentionDays);
        self::assertSame('none', $configuration->effort, 'The effort is dropped unless the host says how the bridge takes it.');
        self::assertCount(5, $configuration->usagesWithoutModel(), 'No model, no usage.');
    }

    public function testTheJudgeOfJoinedFilesBlocksUnlessTheHostTurnsItOff(): void
    {
        self::assertSame(AiConfiguration::REFERENCE_FILE_JUDGE_BLOCK, AiConfiguration::fromArray(['platform' => 'p'])->referenceFileJudge);
        self::assertSame('block', AiConfiguration::fromArray(['platform' => 'p', 'reference_file_judge' => 'block'])->referenceFileJudge);
        self::assertSame('off', AiConfiguration::fromArray(['platform' => 'p', 'reference_file_judge' => 'off'])->referenceFileJudge);
    }

    public function testTheUsagesWithoutModelAreThoseWhoseRangeAndWhoseOwnHaveNone(): void
    {
        $configuration = new AiConfiguration('p', ['fast' => 'small'], [GeneratorUsages::TEXT => 'custom']);

        self::assertSame(
            [GeneratorUsages::PAGE_GENERATION, GeneratorUsages::PAGE_TRANSLATION, GeneratorUsages::COMPONENT],
            array_map(static fn ($usage): string => $usage->id, $configuration->usagesWithoutModel()),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no platform' => [[], '"platform"'];
        yield 'empty platform' => [['platform' => ' '], '"platform"'];
        yield 'platform that is not an id' => [['platform' => 12], '"platform"'];
        yield 'unknown key' => [['platform' => 'p', 'budget' => 10], 'unknown key "budget"'];
        yield 'unknown range' => [['platform' => 'p', 'models' => ['huge' => 'm']], '"huge" is not a range'];
        yield 'empty model' => [['platform' => 'p', 'models' => ['fast' => '']], '"models.fast"'];
        yield 'model that is not a name' => [['platform' => 'p', 'models' => ['fast' => ['m']]], '"models.fast"'];
        yield 'unknown usage' => [['platform' => 'p', 'usages' => ['theliacms.nothing' => 'm']], '"theliacms.nothing" is not a usage'];
        yield 'empty model of an usage' => [['platform' => 'p', 'usages' => [GeneratorUsages::TEXT => ' ']], '"usages.theliacms.text"'];
        yield 'no day' => [['platform' => 'p', 'prompt_retention_days' => 0], '"prompt_retention_days"'];
        yield 'days that are not an integer' => [['platform' => 'p', 'prompt_retention_days' => '30'], '"prompt_retention_days"'];
        yield 'effort that is not a way' => [['platform' => 'p', 'effort' => 'high'], '"effort" is "high"'];
        yield 'effort that is not a string' => [['platform' => 'p', 'effort' => 3], '"effort"'];
        yield 'judge of joined files that is not a mode' => [['platform' => 'p', 'reference_file_judge' => 'warn'], '"reference_file_judge" is "warn", expected one of: block, off'];
        yield 'judge of joined files that is not a string' => [['platform' => 'p', 'reference_file_judge' => false], '"reference_file_judge"'];
        yield 'models that are not a map' => [['platform' => 'p', 'models' => 'small'], '"models" and "usages"'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refused')]
    public function testWhatIsNotAConfigurationIsRefusedAndTheKeyIsNamed(array $values, string $mention): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/openstudio_cms\.ai: .*'.preg_quote($mention, '/').'/');

        AiConfiguration::fromArray($values);
    }

    public function testTheRangeIsNamedByTheLowerCaseNameOfItsTier(): void
    {
        foreach (GeneratorUsages::all() as $usage) {
            self::assertContains(AiConfiguration::rangeOf($usage->tier), ['fast', 'standard', 'advanced']);
        }
    }
}
