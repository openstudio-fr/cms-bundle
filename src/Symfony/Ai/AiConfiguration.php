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

namespace OpenStudio\CmsBundle\Symfony\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\UsageTier;

/**
 * The AI of a Symfony application, as the host writes it under `openstudio_cms.ai`: the id of the service that is its
 * `Symfony\AI\Platform\PlatformInterface`, a model for each range (`fast`, `standard`, `advanced`) and, if it wants, a
 * model for one usage that comes before the model of its range, and how long the prompts are kept.
 *
 * A value, with no dependency on `symfony/ai-platform`: the host that does not install the package gives none.
 */
final readonly class AiConfiguration
{
    public const int DEFAULT_PROMPT_RETENTION_DAYS = 30;

    /** The effort of a request is dropped: the bridge of the platform may refuse an option it does not know. */
    public const string EFFORT_NONE = 'none';

    /** The effort of a request goes to the provider as `output_config.effort`, the form of the API Messages of Anthropic. */
    public const string EFFORT_ANTHROPIC = 'anthropic';

    /** The ways the effort of a request is handed to the platform. */
    public const array EFFORTS = [self::EFFORT_NONE, self::EFFORT_ANTHROPIC];

    /** The keys of `openstudio_cms.ai`. */
    public const array KEYS = ['platform', 'models', 'usages', 'prompt_retention_days', 'effort'];

    /**
     * @param string                $platform            the id of the service that is the platform of the application
     * @param array<string, string> $models              the model of each range, by `fast`, `standard` or `advanced`
     * @param array<string, string> $usages              the model of one usage, by the id of the usage; it comes before the model of the range
     * @param int                   $promptRetentionDays how many days the prompt of a call is kept, at least one
     * @param string                $effort              how the effort of a request reaches the platform: `none` drops it, `anthropic` sends it as `output_config.effort`
     */
    public function __construct(
        public string $platform,
        public array $models = [],
        public array $usages = [],
        public int $promptRetentionDays = self::DEFAULT_PROMPT_RETENTION_DAYS,
        public string $effort = self::EFFORT_NONE,
    ) {
        if ('' === trim($platform)) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "platform" must be the id of a service.');
        }

        $ranges = array_map(static fn (UsageTier $tier): string => self::rangeOf($tier), UsageTier::cases());

        foreach ($models as $range => $model) {
            if (!\in_array($range, $ranges, true)) {
                throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "%s" is not a range of models, expected one of: %s.', $range, implode(', ', $ranges)));
            }

            self::assertModel($model, 'models.'.$range);
        }

        $known = array_map(static fn (GeneratorUsage $usage): string => $usage->id, GeneratorUsages::all());

        foreach ($usages as $usage => $model) {
            if (!\in_array($usage, $known, true)) {
                throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "%s" is not a usage of the product, expected one of: %s.', $usage, implode(', ', $known)));
            }

            self::assertModel($model, 'usages.'.$usage);
        }

        if (!\in_array($effort, self::EFFORTS, true)) {
            throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "effort" is "%s", expected one of: %s.', $effort, implode(', ', self::EFFORTS)));
        }

        if ($promptRetentionDays < 1) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "prompt_retention_days" must be at least 1.');
        }
    }

    /**
     * @param array<string, mixed> $values the keys of `openstudio_cms.ai`
     */
    public static function fromArray(array $values): self
    {
        $unknown = array_diff(array_keys($values), self::KEYS);

        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: unknown key "%s", expected one of: %s.', (string) array_values($unknown)[0], implode(', ', self::KEYS)));
        }

        $platform = $values['platform'] ?? null;
        $models = $values['models'] ?? [];
        $usages = $values['usages'] ?? [];
        $days = $values['prompt_retention_days'] ?? self::DEFAULT_PROMPT_RETENTION_DAYS;
        $effort = $values['effort'] ?? self::EFFORT_NONE;

        if (!\is_string($platform)) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "platform" must be the id of a service.');
        }

        if (!\is_array($models) || !\is_array($usages) || !\is_int($days) || !\is_string($effort)) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "models" and "usages" are maps, "prompt_retention_days" an integer, "effort" a string.');
        }

        /* @var array<string, string> $models */
        /* @var array<string, string> $usages */
        return new self($platform, $models, $usages, $days, $effort);
    }

    /**
     * The model a usage runs on: its own if the host gave one, else the one of its range; null when neither is set.
     */
    public function modelFor(GeneratorUsage $usage): ?string
    {
        return $this->usages[$usage->id] ?? $this->models[self::rangeOf($usage->tier)] ?? null;
    }

    /**
     * The usages that have no model: the ones a call refuses as turned off.
     *
     * @return list<GeneratorUsage>
     */
    public function usagesWithoutModel(): array
    {
        return array_values(array_filter(GeneratorUsages::all(), fn (GeneratorUsage $usage): bool => null === $this->modelFor($usage)));
    }

    /** The name of a range in the configuration: the lower-case name of its tier. */
    public static function rangeOf(UsageTier $tier): string
    {
        return strtolower($tier->name);
    }

    private static function assertModel(mixed $model, string $key): void
    {
        if (!\is_string($model) || '' === trim($model)) {
            throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "%s" must be the name of a model.', $key));
        }
    }
}
