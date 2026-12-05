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
 * model for one usage that comes before the model of its range, how long the prompts are kept, and whether the judge of
 * the files joined to a brief or to the request of a component runs before the call.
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

    /** A file joined to a brief or to the request of a component is judged before the call, which is refused when the file instructs or the judge cannot say. */
    public const string REFERENCE_FILE_JUDGE_BLOCK = 'block';

    /** No file is judged: a joined file reaches the model unjudged, still wrapped as untrusted data. */
    public const string REFERENCE_FILE_JUDGE_OFF = 'off';

    /** The modes of the judge of joined files. */
    public const array REFERENCE_FILE_JUDGES = [self::REFERENCE_FILE_JUDGE_BLOCK, self::REFERENCE_FILE_JUDGE_OFF];

    /** The keys of `openstudio_cms.ai`. */
    public const array KEYS = ['platform', 'models', 'usages', 'prompt_retention_days', 'effort', 'reference_file_judge'];

    /**
     * @param string                $platform            the id of the service that is the platform of the application
     * @param array<string, string> $models              the model of each range, by `fast`, `standard` or `advanced`
     * @param array<string, string> $usages              the model of one usage, by the id of the usage; it comes before the model of the range
     * @param int                   $promptRetentionDays how many days the prompt of a call is kept, at least one
     * @param string                $effort              how the effort of a request reaches the platform: `none` drops it, `anthropic` sends it as `output_config.effort`
     * @param string                $referenceFileJudge  `block` judges a joined file before the call and refuses it when the file instructs or the judge cannot say, `off` judges none
     */
    public function __construct(
        public string $platform,
        public array $models = [],
        public array $usages = [],
        public int $promptRetentionDays = self::DEFAULT_PROMPT_RETENTION_DAYS,
        public string $effort = self::EFFORT_NONE,
        public string $referenceFileJudge = self::REFERENCE_FILE_JUDGE_BLOCK,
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

        if (!\in_array($referenceFileJudge, self::REFERENCE_FILE_JUDGES, true)) {
            throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "reference_file_judge" is "%s", expected one of: %s.', $referenceFileJudge, implode(', ', self::REFERENCE_FILE_JUDGES)));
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

        foreach (self::KEYS as $key) {
            if (self::isEnvironmentPlaceholder($values[$key] ?? null)) {
                throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "%s" cannot be given by an environment variable: the AI is wired when the container is built, which is before the variable is read. Only the name of a model (`models.fast`, `usages.<usage>`) may be one.', $key));
            }
        }

        $platform = $values['platform'] ?? null;
        $models = $values['models'] ?? [];
        $usages = $values['usages'] ?? [];
        $days = $values['prompt_retention_days'] ?? self::DEFAULT_PROMPT_RETENTION_DAYS;
        $effort = $values['effort'] ?? self::EFFORT_NONE;
        $judge = $values['reference_file_judge'] ?? self::REFERENCE_FILE_JUDGE_BLOCK;

        if (!\is_string($platform)) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "platform" must be the id of a service.');
        }

        if (!\is_array($models) || !\is_array($usages) || !\is_int($days) || !\is_string($effort) || !\is_string($judge)) {
            throw new \InvalidArgumentException('openstudio_cms.ai: "models" and "usages" are maps, "prompt_retention_days" an integer, "effort" and "reference_file_judge" strings.');
        }

        /* @var array<string, string> $models */
        /* @var array<string, string> $usages */
        return new self($platform, $models, $usages, $days, $effort, $judge);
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

    /**
     * What Symfony puts in a configuration value written `%env(...)%` while the container is built (`env_<16 hex digits>_<processor and
     * name>_<32 hex digits>`): the value itself is read when the container runs.
     */
    private static function isEnvironmentPlaceholder(mixed $value): bool
    {
        return \is_string($value) && 1 === preg_match('/^env_[0-9a-f]{16}_.+_[0-9a-f]{32}$/', $value);
    }

    private static function assertModel(mixed $model, string $key): void
    {
        if (!\is_string($model) || '' === trim($model)) {
            throw new \InvalidArgumentException(\sprintf('openstudio_cms.ai: "%s" must be the name of a model.', $key));
        }
    }
}
