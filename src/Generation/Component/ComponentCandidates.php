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

namespace OpenStudio\CmsBundle\Generation\Component;

use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\ProvenanceNormalizer;

/**
 * The calls of the generator of components, read back from the ledger: a
 * candidate to look at, and the history of a component.
 */
final readonly class ComponentCandidates
{
    public function __construct(
        private GenerationHistory $history,
        private GenerationLedger $ledger,
    ) {
    }

    public function find(int $logId): ?ComponentCandidate
    {
        $this->history->interruptStale(GenerationTarget::TYPE_COMPONENT);

        $row = $this->ledger->find($logId);

        return null === $row || GenerationTarget::TYPE_COMPONENT !== $row->values->targetType ? null : self::fromRow($row);
    }

    /**
     * The calls that changed a component, the latest first.
     *
     * @return list<ComponentCandidate>
     */
    public function history(int $componentId, int $limit = 20): array
    {
        $this->history->interruptStale(GenerationTarget::TYPE_COMPONENT, $componentId);

        return array_map(self::fromRow(...), $this->ledger->history(GenerationTarget::TYPE_COMPONENT, $componentId, null, $limit));
    }

    /**
     * Files the calls that made a new component under its row once it is
     * kept, so its history starts with the request it came from.
     *
     * @param list<int> $logIds
     */
    public function attach(array $logIds, int $componentId): void
    {
        $this->ledger->retarget($logIds, GenerationTarget::TYPE_COMPONENT, 0, $componentId);
    }

    /**
     * What a call keeps in the `document` of its row: the component as the
     * answer wrote it (`json()`), with the name it was copied
     * from and why after a copy; for a call that found the component the
     * site already has, its name and the reason, and no component.
     */
    public static function documentOf(?SiteComponent $component, ?string $existing = null, ?string $basedOn = null, string $reason = ''): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT;

        if (null === $component) {
            return json_encode(['outcome' => ComponentCandidate::EXISTING, 'existing' => $existing, 'reason' => $reason], $flags);
        }

        if (null === $basedOn) {
            return self::json($component);
        }

        return json_encode(['outcome' => ComponentCandidate::COMPONENT, 'based_on' => $basedOn, 'reason' => $reason] + json_decode(self::json($component), true, 8, \JSON_THROW_ON_ERROR), $flags);
    }

    /**
     * The component as the answer wrote it (`json()`), or null
     * when the row holds none: a row that says `existing` never holds one,
     * whatever else it carries. A row written before the outcomes has no
     * `outcome` and is a component.
     */
    public static function componentOf(?string $json): ?SiteComponent
    {
        $answer = json_decode((string) $json, true);

        if (!\is_array($answer) || !\is_string($answer['code'] ?? null) || ComponentCandidate::COMPONENT !== ($answer['outcome'] ?? ComponentCandidate::COMPONENT)) {
            return null;
        }

        $props = json_decode(\is_string($answer['props'] ?? null) ? $answer['props'] : '', true);
        $sample = json_decode(\is_string($answer['sample'] ?? null) ? $answer['sample'] : '', true);

        return new SiteComponent(
            $answer['code'],
            (string) ($answer['label'] ?? ''),
            (string) ($answer['description'] ?? ''),
            \is_array($props) && array_is_list($props) ? array_values(array_filter($props, 'is_array')) : [],
            \is_array($sample) ? $sample : [],
            (string) ($answer['template'] ?? ''),
            (string) ($answer['css'] ?? ''),
        );
    }

    /**
     * The component as the answer writes it: props and sample as JSON strings.
     */
    public static function json(SiteComponent $component): string
    {
        return json_encode([
            'code' => $component->code,
            'label' => $component->label,
            'description' => $component->description,
            'props' => json_encode($component->props, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'sample' => json_encode((object) $component->sample, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'template' => $component->template,
            'css' => $component->css,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT);
    }

    private static function fromRow(LedgerEntry $row): ComponentCandidate
    {
        $answer = json_decode((string) $row->values->document, true);
        $answer = \is_array($answer) ? $answer : [];
        $existing = ComponentCandidate::EXISTING === ($answer['outcome'] ?? null);

        return new ComponentCandidate(
            (int) $row->id,
            (string) $row->values->kind,
            (string) $row->values->status,
            (string) $row->values->prompt,
            (int) $row->values->targetId,
            (string) $row->values->locale,
            GenerationHistory::STATUS_DONE === $row->values->status ? self::componentOf($row->values->document)?->withProvenance(ProvenanceNormalizer::normalize($row->values->provenance)) : null,
            $row->values->error,
            (float) $row->values->costUsd,
            (int) $row->values->turns,
            (int) $row->values->durationMs,
            $row->createdAt,
            $existing && GenerationHistory::STATUS_DONE === $row->values->status ? ComponentCandidate::EXISTING : ComponentCandidate::COMPONENT,
            $existing && \is_string($answer['existing'] ?? null) ? $answer['existing'] : null,
            \is_string($answer['based_on'] ?? null) ? $answer['based_on'] : null,
            \is_string($answer['reason'] ?? null) ? $answer['reason'] : '',
        );
    }
}
