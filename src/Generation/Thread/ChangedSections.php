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

namespace OpenStudio\CmsBundle\Generation\Thread;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;

/**
 * The sections a turn changed (ADR 23, amended): worked out by the server from the draft the turn was given and the
 * one it wrote, whatever the reply of the model says. A section is changed when it is new, when what it holds or
 * how it looks differs, or when it is gone. A section moved and otherwise kept is not.
 */
final class ChangedSections
{
    /**
     * @param Document|null $before the draft the turn was given; null for a brief, which writes every section anew
     *
     * @return list<string> the ids of the sections of the draft written that are new or differ, in their order, then the ids of the sections gone, in theirs
     */
    public static function between(?Document $before, Document $after): array
    {
        $kept = [];

        foreach (null === $before ? [] : $before->sections as $section) {
            $kept[$section->id] = $section;
        }

        $changed = [];

        foreach ($after->sections as $section) {
            $previous = $kept[$section->id] ?? null;
            unset($kept[$section->id]);

            if (null === $previous || self::canonical($previous->toArray()) !== self::canonical($section->toArray())) {
                $changed[] = $section->id;
            }
        }

        return [...$changed, ...array_map(static fn (Section $section): string => $section->id, array_values($kept))];
    }

    /**
     * The keys of every object in one order: a model that writes the props of a section it keeps in another order
     * has not changed it.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(static fn (mixed $item): mixed => \is_array($item) ? self::canonical($item) : $item, $value);
    }

    /**
     * The list as the ledger keeps it: null when the turn changed nothing.
     *
     * @param list<string> $ids
     */
    public static function json(array $ids): ?string
    {
        return [] === $ids ? null : json_encode($ids, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
